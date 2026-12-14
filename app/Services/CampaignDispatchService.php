<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignChannel;
use App\Models\CampaignRecipient;
use App\Models\CrmLead;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CampaignDispatchService
{
    public const EMAIL_PROVIDERS = ['smtp', 'resend', 'brevo', 'mailgun', 'log'];
    public const WHATSAPP_PROVIDERS = ['wa_me', 'meta_cloud', 'webhook'];
    private const SECRET_KEYS = ['password', 'api_key', 'access_token', 'token', 'secret'];

    public function ensureTables(): void
    {
        if (
            ! Schema::hasTable('campaign_channels')
            || ! Schema::hasTable('campaigns')
            || ! Schema::hasTable('campaign_recipients')
        ) {
            try {
                Artisan::call('migrate', [
                    '--path' => 'database/migrations/2026_11_27_000011_create_netcoder_campaigns_tables.php',
                    '--force' => true,
                ]);
            } catch (\Throwable) {
                // Concurrent migration race
            }
        }

        if (Schema::hasTable('campaign_channels')) {
            CampaignChannel::query()->firstOrCreate(
                ['channel' => 'email', 'provider' => 'smtp'],
                [
                    'is_active' => false,
                    'config_json' => [
                        'host' => env('MAIL_HOST', 'smtp.gmail.com'),
                        'port' => (string) env('MAIL_PORT', '587'),
                        'encryption' => 'tls',
                        'username' => '',
                        'password' => '',
                        'from_email' => env('MAIL_FROM_ADDRESS', 'hello@netcoder.in'),
                        'from_name' => 'Netcoder Technology',
                    ],
                ]
            );
            CampaignChannel::query()->firstOrCreate(
                ['channel' => 'email', 'provider' => 'log'],
                [
                    'is_active' => ! CampaignChannel::query()->where('channel', 'email')->where('is_active', true)->exists(),
                    'config_json' => [
                        'from_email' => env('MAIL_FROM_ADDRESS', 'hello@netcoder.in'),
                        'from_name' => 'Netcoder Technology',
                    ],
                ]
            );
            CampaignChannel::query()->firstOrCreate(
                ['channel' => 'whatsapp', 'provider' => 'wa_me'],
                [
                    'is_active' => ! CampaignChannel::query()->where('channel', 'whatsapp')->where('is_active', true)->exists(),
                    'config_json' => [
                        'country_code' => '91',
                        'signature' => 'Netcoder Technology Admissions',
                    ],
                ]
            );

            // Sanitize any legacy .local or focotech sender addresses in campaign_channels
            try {
                $emailChannels = CampaignChannel::query()->where('channel', 'email')->get();
                foreach ($emailChannels as $chan) {
                    $c = $chan->config_json ?? [];
                    $fe = (string) ($c['from_email'] ?? '');
                    if ($fe === '' || str_contains(strtolower($fe), 'focotech') || str_ends_with(strtolower($fe), '.local')) {
                        $c['from_email'] = $chan->provider === 'resend' ? 'onboarding@resend.dev' : 'hello@netcoder.in';
                        $chan->config_json = $c;
                        $chan->save();
                    }
                }
            } catch (\Throwable) {
                // Ignore if DB not ready
            }
        }
    }

    public function getChannelSettings(): array
    {
        $this->ensureTables();

        $channels = CampaignChannel::query()->get();
        $email = [];
        $whatsapp = [];
        $activeEmail = 'log';
        $activeWhatsapp = 'wa_me';

        foreach ($channels as $row) {
            $cfg = $row->config_json ?? [];
            $sanitized = [];
            foreach ($cfg as $k => $v) {
                if (in_array($k, self::SECRET_KEYS, true)) {
                    $sanitized[$k] = '';
                    $sanitized["has_{$k}"] = ! empty($v);
                } else {
                    $sanitized[$k] = $v;
                }
            }

            if ($row->channel === 'email') {
                $fe = strtolower(trim((string) ($sanitized['from_email'] ?? '')));
                if ($row->provider === 'resend' && ($fe === '' || str_ends_with($fe, '.local') || str_contains($fe, 'focotech'))) {
                    $sanitized['from_email'] = 'onboarding@resend.dev';
                } elseif ($fe === '' || str_ends_with($fe, '.local') || str_contains($fe, 'focotech')) {
                    $sanitized['from_email'] = 'hello@netcoder.in';
                }
                $email[$row->provider] = $sanitized;
                if ($row->is_active) {
                    $activeEmail = $row->provider;
                }
            } else {
                $whatsapp[$row->provider] = $sanitized;
                if ($row->is_active) {
                    $activeWhatsapp = $row->provider;
                }
            }
        }

        return [
            'active_email_provider' => $activeEmail,
            'active_whatsapp_provider' => $activeWhatsapp,
            'email' => $email,
            'whatsapp' => $whatsapp,
        ];
    }

    public function saveChannelConfig(string $channel, string $provider, array $config, bool $activate, ?int $actorId = null): CampaignChannel
    {
        $this->ensureTables();

        $existing = CampaignChannel::query()
            ->where('channel', $channel)
            ->where('provider', $provider)
            ->first();

        $prevConfig = $existing?->config_json ?? [];
        $merged = array_merge($prevConfig, $config);

        // Preserve existing secrets if left blank during edit
        foreach (self::SECRET_KEYS as $secretKey) {
            if (array_key_exists($secretKey, $config) && trim((string) $config[$secretKey]) === '' && ! empty($prevConfig[$secretKey])) {
                $merged[$secretKey] = $prevConfig[$secretKey];
            }
        }

        if ($channel === 'email') {
            $fromEmail = strtolower(trim((string) ($merged['from_email'] ?? '')));
            if ($provider === 'resend' && ($fromEmail === '' || str_ends_with($fromEmail, '.local') || str_ends_with($fromEmail, '.test') || str_contains($fromEmail, 'focotech') || str_contains($fromEmail, 'localhost'))) {
                $merged['from_email'] = 'onboarding@resend.dev';
            } elseif ($fromEmail === '' || str_ends_with($fromEmail, '.local') || str_contains($fromEmail, 'focotech')) {
                $merged['from_email'] = 'hello@netcoder.in';
            }
        }

        if ($activate) {
            CampaignChannel::query()->where('channel', $channel)->update(['is_active' => false]);
        }

        return CampaignChannel::query()->updateOrCreate(
            ['channel' => $channel, 'provider' => $provider],
            [
                'is_active' => $activate ? true : ($existing?->is_active ?? false),
                'config_json' => $merged,
                'updated_by' => $actorId,
            ]
        );
    }

    public function getActiveChannel(string $channel): ?CampaignChannel
    {
        $this->ensureTables();

        return CampaignChannel::query()
            ->where('channel', $channel)
            ->where('is_active', true)
            ->first()
            ?? CampaignChannel::query()->where('channel', $channel)->first();
    }

    public function testEmail(string $toEmail, ?string $subject = null, ?string $message = null): array
    {
        $this->ensureTables();
        $channel = $this->getActiveChannel('email');
        $provider = $channel?->provider ?? 'log';
        $cfg = $channel?->config_json ?? [];

        $sub = $subject ?: 'Netcoder Campaigns Test Email';
        $body = $message ?: 'Your Netcoder Campaigns email configuration is working cleanly.';

        $this->deliverEmail(
            $provider,
            $cfg,
            $toEmail,
            'Netcoder Admin Test',
            $sub,
            $body,
            null,
            null,
            null,
            null
        );

        return ['provider' => $provider, 'to' => $toEmail];
    }

    public function testWhatsApp(string $phone, ?string $message = null): array
    {
        $this->ensureTables();
        $channel = $this->getActiveChannel('whatsapp');
        $provider = $channel?->provider ?? 'wa_me';
        $cfg = $channel?->config_json ?? [];
        $text = $message ?: 'Hello from Netcoder Technology! Your WhatsApp campaign channel is configured.';

        $result = $this->deliverWhatsApp($provider, $cfg, $phone, 'Test Contact', $text, null, null);

        return ['provider' => $provider, ...$result];
    }

    public function dispatchCampaign(Campaign $campaign): Campaign
    {
        $this->ensureTables();

        $campaign->update(['status' => 'sending']);
        $contacts = $this->resolveAudienceContacts($campaign);

        $emailChannel = $this->getActiveChannel('email');
        $waChannel = $this->getActiveChannel('whatsapp');

        $totalOps = 0;
        $sent = 0;
        $failed = 0;

        foreach ($contacts as $contact) {
            $renderedBody = $this->renderVariables($campaign->body, $contact);
            $renderedSubject = $this->renderVariables($campaign->subject ?: $campaign->name, $contact);

            if (in_array($campaign->channel, ['email', 'both'], true) && ! empty($contact['email'])) {
                $totalOps++;
                $rec = $this->dispatchSingleEmail($campaign, $emailChannel, $contact, $renderedSubject, $renderedBody);
                if ($rec->status === 'sent') {
                    $sent++;
                } else {
                    $failed++;
                }
            }

            if (in_array($campaign->channel, ['whatsapp', 'both'], true) && ! empty($contact['phone'])) {
                $totalOps++;
                $rec = $this->dispatchSingleWhatsApp($campaign, $waChannel, $contact, $renderedBody);
                if (in_array($rec->status, ['sent', 'manual_link'], true)) {
                    $sent++;
                } else {
                    $failed++;
                }
            }
        }

        $finalStatus = $failed > 0 && $sent === 0 ? 'failed' : 'sent';
        $campaign->update([
            'status' => $campaign->is_automation_enabled ? 'active' : $finalStatus,
            'sent_at' => now(),
            'total_recipients' => $totalOps,
            'sent_count' => $campaign->is_automation_enabled ? ($campaign->sent_count + $sent) : $sent,
            'failed_count' => $campaign->is_automation_enabled ? ($campaign->failed_count + $failed) : $failed,
        ]);

        return $campaign->fresh();
    }

    public function triggerLeadAutomation(CrmLead $lead, string $event = 'auto_lead_created'): int
    {
        try {
            $this->ensureTables();
        } catch (\Throwable) {
            return 0;
        }

        $automations = Campaign::query()
            ->where('is_automation_enabled', true)
            ->where('trigger_type', $event)
            ->get();

        if ($automations->isEmpty()) {
            return 0;
        }

        $emailChannel = $this->getActiveChannel('email');
        $waChannel = $this->getActiveChannel('whatsapp');
        $dispatched = 0;

        $contact = [
            'name' => $lead->name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'course' => $lead->course_interest ?: 'Netcoder Programs',
        ];

        foreach ($automations as $campaign) {
            $body = $this->renderVariables($campaign->body, $contact);
            $subject = $this->renderVariables($campaign->subject ?: $campaign->name, $contact);
            $sentDelta = 0;
            $failDelta = 0;

            if (in_array($campaign->channel, ['email', 'both'], true) && ! empty($lead->email)) {
                $rec = $this->dispatchSingleEmail($campaign, $emailChannel, $contact, $subject, $body);
                $rec->status === 'sent' ? $sentDelta++ : $failDelta++;
                $dispatched++;
            }

            if (in_array($campaign->channel, ['whatsapp', 'both'], true) && ! empty($lead->phone)) {
                $rec = $this->dispatchSingleWhatsApp($campaign, $waChannel, $contact, $body);
                in_array($rec->status, ['sent', 'manual_link'], true) ? $sentDelta++ : $failDelta++;
                $dispatched++;
            }

            $campaign->increment('total_recipients', $sentDelta + $failDelta);
            if ($sentDelta > 0) {
                $campaign->increment('sent_count', $sentDelta);
            }
            if ($failDelta > 0) {
                $campaign->increment('failed_count', $failDelta);
            }
            $campaign->update(['sent_at' => now()]);
        }

        return $dispatched;
    }

    /**
     * @return array<int, array{name:string,email:?string,phone:?string,course:string}>
     */
    private function resolveAudienceContacts(Campaign $campaign): array
    {
        $contacts = [];
        $seen = [];

        $push = function (string $name, ?string $email, ?string $phone, string $course) use (&$contacts, &$seen): void {
            $key = strtolower(trim((string) $email)).'|'.preg_replace('/\D+/', '', (string) $phone);
            if ($key === '|' || isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $contacts[] = [
                'name' => $name ?: 'Student',
                'email' => $email ? trim($email) : null,
                'phone' => $phone ? trim($phone) : null,
                'course' => $course ?: 'Netcoder Courses',
            ];
        };

        if (in_array($campaign->audience, ['crm_all', 'crm_status', 'all_contacts'], true)) {
            $query = CrmLead::query();
            if ($campaign->audience === 'crm_status' && $campaign->audience_filter) {
                $query->where('status', $campaign->audience_filter);
            }
            foreach ($query->orderBy('id')->get() as $lead) {
                $push($lead->name, $lead->email, $lead->phone, $lead->course_interest ?: 'Netcoder Courses');
            }
        }

        if (in_array($campaign->audience, ['students_all', 'all_contacts'], true)) {
            foreach (User::query()->where('role', User::ROLE_STUDENT)->where('status', 'active')->get() as $student) {
                $push($student->name, $student->email, $student->phone, 'Netcoder LMS');
            }
        }

        if ($campaign->audience === 'custom' && $campaign->custom_recipients) {
            $tokens = preg_split('/[\r\n,;]+/', $campaign->custom_recipients) ?: [];
            foreach ($tokens as $raw) {
                $item = trim($raw);
                if ($item === '') {
                    continue;
                }
                if (filter_var($item, FILTER_VALIDATE_EMAIL)) {
                    $push(ucfirst(strtok($item, '@') ?: 'Recipient'), $item, null, 'Netcoder Courses');
                } else {
                    $push('Recipient', null, $item, 'Netcoder Courses');
                }
            }
        }

        return $contacts;
    }

    private function renderVariables(string $template, array $contact): string
    {
        return str_replace(
            ['{{name}}', '{{course}}', '{{email}}', '{{phone}}'],
            [$contact['name'] ?? '', $contact['course'] ?? '', $contact['email'] ?? '', $contact['phone'] ?? ''],
            $template
        );
    }

    private function dispatchSingleEmail(
        Campaign $campaign,
        ?CampaignChannel $channel,
        array $contact,
        string $subject,
        string $body
    ): CampaignRecipient {
        $provider = $channel?->provider ?? 'log';
        $cfg = $channel?->config_json ?? [];

        try {
            $this->deliverEmail(
                $provider,
                $cfg,
                (string) $contact['email'],
                (string) $contact['name'],
                $subject,
                $body,
                $campaign->image_path,
                $campaign->image_url,
                $campaign->brochure_path,
                $campaign->brochure_url
            );

            return CampaignRecipient::query()->create([
                'campaign_id' => $campaign->id,
                'recipient_name' => $contact['name'],
                'email' => $contact['email'],
                'phone' => $contact['phone'],
                'channel' => 'email',
                'status' => 'sent',
                'sent_at' => now(),
            ]);
        } catch (\Throwable $e) {
            return CampaignRecipient::query()->create([
                'campaign_id' => $campaign->id,
                'recipient_name' => $contact['name'],
                'email' => $contact['email'],
                'phone' => $contact['phone'],
                'channel' => 'email',
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ]);
        }
    }

    private function dispatchSingleWhatsApp(
        Campaign $campaign,
        ?CampaignChannel $channel,
        array $contact,
        string $body
    ): CampaignRecipient {
        $provider = $channel?->provider ?? 'wa_me';
        $cfg = $channel?->config_json ?? [];

        try {
            $res = $this->deliverWhatsApp(
                $provider,
                $cfg,
                (string) $contact['phone'],
                (string) $contact['name'],
                $body,
                $campaign->image_url,
                $campaign->brochure_url
            );

            return CampaignRecipient::query()->create([
                'campaign_id' => $campaign->id,
                'recipient_name' => $contact['name'],
                'email' => $contact['email'],
                'phone' => $contact['phone'],
                'channel' => 'whatsapp',
                'status' => $res['status'],
                'wa_link' => $res['wa_link'] ?? null,
                'sent_at' => $res['status'] === 'sent' ? now() : null,
            ]);
        } catch (\Throwable $e) {
            return CampaignRecipient::query()->create([
                'campaign_id' => $campaign->id,
                'recipient_name' => $contact['name'],
                'email' => $contact['email'],
                'phone' => $contact['phone'],
                'channel' => 'whatsapp',
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ]);
        }
    }

    private function deliverEmail(
        string $provider,
        array $cfg,
        string $toEmail,
        string $toName,
        string $subject,
        string $textBody,
        ?string $imagePath,
        ?string $imageUrl,
        ?string $brochurePath,
        ?string $brochureUrl
    ): void {
        $fromEmail = (string) ($cfg['from_email'] ?? env('MAIL_FROM_ADDRESS', 'hello@netcoder.in'));
        $fromName = (string) ($cfg['from_name'] ?? 'Netcoder Technology');
        $html = $this->buildEmailHtml($toName, $subject, $textBody, $imageUrl, $brochureUrl);

        if ($provider === 'resend') {
            $apiKey = (string) ($cfg['api_key'] ?? '');
            if ($apiKey === '') {
                throw new \RuntimeException('Resend API key is not configured.');
            }

            // Resend domain safety: fallback to official sandbox address if local or unverified placeholder
            $cleanFrom = strtolower(trim($fromEmail));
            if ($cleanFrom === '' || str_ends_with($cleanFrom, '.local') || str_ends_with($cleanFrom, '.test') || str_contains($cleanFrom, 'focotech') || str_contains($cleanFrom, 'localhost')) {
                $fromEmail = 'onboarding@resend.dev';
            }

            $payload = [
                'from' => "{$fromName} <{$fromEmail}>",
                'to' => [$toEmail],
                'subject' => $subject,
                'html' => $html,
                'text' => $textBody,
            ];
            $attachments = $this->collectApiAttachments($imagePath, $brochurePath);
            if (! empty($attachments)) {
                $payload['attachments'] = $attachments;
            }
            $resp = Http::withToken($apiKey)->timeout(15)->post('https://api.resend.com/emails', $payload);
            if ($resp->failed()) {
                $errJson = $resp->json();
                $resendMsg = is_array($errJson) ? ($errJson['message'] ?? '') : '';
                $statusCode = $resp->status();

                if (str_contains(strtolower($resendMsg), 'domain is not verified')) {
                    throw new \RuntimeException(
                        "Resend domain verification required: {$resendMsg}. " .
                        "To test without DNS configuration, set From Email to 'onboarding@resend.dev' in Provider Settings (Resend sandbox will deliver to your registered account email). " .
                        "For full broadcasting to student/CRM leads, verify your custom domain on https://resend.com/domains."
                    );
                }

                if (str_contains(strtolower($resendMsg), 'can only send to')) {
                    throw new \RuntimeException(
                        "Resend sandbox limitation: {$resendMsg}. " .
                        "With 'onboarding@resend.dev', Resend only allows testing to your registered account email. " .
                        "To send campaigns to all students, add and verify your domain at https://resend.com/domains."
                    );
                }

                throw new \RuntimeException('Resend error: ' . ($resendMsg ?: $resp->body()));
            }

            return;
        }

        if ($provider === 'brevo') {
            $apiKey = (string) ($cfg['api_key'] ?? '');
            if ($apiKey === '') {
                throw new \RuntimeException('Brevo API key is not configured.');
            }
            $payload = [
                'sender' => ['name' => $fromName, 'email' => $fromEmail],
                'to' => [['email' => $toEmail, 'name' => $toName]],
                'subject' => $subject,
                'htmlContent' => $html,
                'textContent' => $textBody,
            ];
            $attachments = $this->collectBrevoAttachments($imagePath, $brochurePath);
            if (! empty($attachments)) {
                $payload['attachment'] = $attachments;
            }
            $resp = Http::withHeaders(['api-key' => $apiKey])->timeout(15)->post('https://api.brevo.com/v3/smtp/email', $payload);
            if ($resp->failed()) {
                throw new \RuntimeException('Brevo error: '.$resp->body());
            }

            return;
        }

        if ($provider === 'mailgun') {
            $apiKey = (string) ($cfg['api_key'] ?? '');
            $domain = (string) ($cfg['domain'] ?? '');
            $region = ($cfg['region'] ?? 'us') === 'eu' ? 'api.eu.mailgun.net' : 'api.mailgun.net';
            if ($apiKey === '' || $domain === '') {
                throw new \RuntimeException('Mailgun domain and API key are required.');
            }
            $resp = Http::withBasicAuth('api', $apiKey)
                ->asForm()
                ->timeout(15)
                ->post("https://{$region}/v3/{$domain}/messages", [
                    'from' => "{$fromName} <{$fromEmail}>",
                    'to' => $toEmail,
                    'subject' => $subject,
                    'html' => $html,
                    'text' => $textBody,
                ]);
            if ($resp->failed()) {
                throw new \RuntimeException('Mailgun error: '.$resp->body());
            }

            return;
        }

        // SMTP or Log via Laravel Mailer
        if ($provider === 'smtp') {
            $host = (string) ($cfg['host'] ?? '');
            if ($host === '') {
                throw new \RuntimeException('SMTP Host is required.');
            }
            Config::set('mail.default', 'smtp');
            Config::set('mail.mailers.smtp.host', $host);
            Config::set('mail.mailers.smtp.port', (int) ($cfg['port'] ?? 587));
            Config::set('mail.mailers.smtp.username', $cfg['username'] ?? null);
            Config::set('mail.mailers.smtp.password', $cfg['password'] ?? null);
            Config::set('mail.mailers.smtp.scheme', ($cfg['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp');
        } else {
            Config::set('mail.default', 'log');
        }
        Config::set('mail.from.address', $fromEmail);
        Config::set('mail.from.name', $fromName);

        Mail::mailer($provider === 'smtp' ? 'smtp' : 'log')->html($html, function ($m) use ($toEmail, $toName, $subject, $imagePath, $brochurePath) {
            $m->to($toEmail, $toName)->subject($subject);
            if ($imagePath && Storage::disk('public')->exists($imagePath)) {
                $m->attach(Storage::disk('public')->path($imagePath));
            }
            if ($brochurePath && Storage::disk('public')->exists($brochurePath)) {
                $m->attach(Storage::disk('public')->path($brochurePath));
            }
        });
    }

    /**
     * @return array{status:string,wa_link?:string}
     */
    private function deliverWhatsApp(
        string $provider,
        array $cfg,
        string $phone,
        string $name,
        string $message,
        ?string $imageUrl,
        ?string $brochureUrl
    ): array {
        $cc = preg_replace('/\D+/', '', (string) ($cfg['country_code'] ?? '91')) ?: '91';
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen($digits) === 10) {
            $digits = $cc.$digits;
        }
        if ($digits === '') {
            throw new \RuntimeException('Valid phone number is required.');
        }

        $fullMessage = $message;
        if ($imageUrl) {
            $fullMessage .= "\n\nPoster: {$imageUrl}";
        }
        if ($brochureUrl) {
            $fullMessage .= "\nBrochure: {$brochureUrl}";
        }

        if ($provider === 'meta_cloud') {
            $phoneId = (string) ($cfg['phone_number_id'] ?? '');
            $token = (string) ($cfg['access_token'] ?? '');
            $version = (string) ($cfg['api_version'] ?? 'v21.0');
            if ($phoneId === '' || $token === '') {
                throw new \RuntimeException('Meta Phone Number ID and Access Token are required.');
            }

            $payload = $imageUrl
                ? [
                    'messaging_product' => 'whatsapp',
                    'to' => $digits,
                    'type' => 'image',
                    'image' => ['link' => $imageUrl, 'caption' => $fullMessage],
                ]
                : [
                    'messaging_product' => 'whatsapp',
                    'to' => $digits,
                    'type' => 'text',
                    'text' => ['body' => $fullMessage],
                ];

            $resp = Http::withToken($token)
                ->timeout(15)
                ->post("https://graph.facebook.com/{$version}/{$phoneId}/messages", $payload);

            if ($resp->failed()) {
                throw new \RuntimeException('Meta WhatsApp API error: '.$resp->body());
            }

            return ['status' => 'sent'];
        }

        if ($provider === 'webhook') {
            $url = (string) ($cfg['webhook_url'] ?? '');
            $token = (string) ($cfg['token'] ?? '');
            if ($url === '') {
                throw new \RuntimeException('WhatsApp BSP Webhook URL is required.');
            }

            $req = Http::timeout(15);
            if ($token !== '') {
                $req = $req->withToken($token);
            }

            $resp = $req->post($url, [
                'phone' => "+{$digits}",
                'name' => $name,
                'message' => $fullMessage,
                'image_url' => $imageUrl,
                'brochure_url' => $brochureUrl,
                'template_name' => $cfg['template_name'] ?? null,
            ]);

            if ($resp->failed()) {
                throw new \RuntimeException('WhatsApp Webhook error: '.$resp->body());
            }

            return ['status' => 'sent'];
        }

        // CRM 1-click wa.me link
        return [
            'status' => 'manual_link',
            'wa_link' => 'https://wa.me/'.$digits.'?text='.rawurlencode($fullMessage),
        ];
    }

    private function buildEmailHtml(
        string $name,
        string $subject,
        string $textBody,
        ?string $imageUrl,
        ?string $brochureUrl
    ): string {
        $safeSub = e($subject);
        $safeBody = nl2br(e($textBody));
        $imgBlock = $imageUrl
            ? '<div style="margin-bottom:18px;"><img src="'.e($imageUrl).'" alt="Campaign Banner" style="max-width:100%;border-radius:8px;border:1px solid #e5e7eb;" /></div>'
            : '';
        $brochureBlock = $brochureUrl
            ? '<p style="margin-top:18px;"><a href="'.e($brochureUrl).'" style="display:inline-block;background:#FF5830;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:bold;">Download Brochure</a></p>'
            : '';

        return <<<HTML
<div style="font-family:Inter,Arial,sans-serif;background:#F7F7F8;padding:24px;color:#101010;">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #E5E7EB;border-radius:8px;overflow:hidden;">
    <div style="background:#101010;padding:16px 24px;color:#ffffff;font-weight:bold;font-size:15px;">
      Netcoder Technology · <span style="color:#FF5830;">{$safeSub}</span>
    </div>
    <div style="padding:24px;font-size:14px;line-height:1.6;color:#1F2937;">
      {$imgBlock}
      <div>{$safeBody}</div>
      {$brochureBlock}
      <hr style="border:none;border-top:1px solid #E5E7EB;margin:24px 0 12px;" />
      <p style="font-size:11px;color:#6B7280;margin:0;">Sent via Netcoder Campaigns to {$name}.</p>
    </div>
  </div>
</div>
HTML;
    }

    private function collectApiAttachments(?string $imagePath, ?string $brochurePath): array
    {
        $items = [];
        foreach ([$imagePath, $brochurePath] as $path) {
            if ($path && Storage::disk('public')->exists($path)) {
                $items[] = [
                    'filename' => basename($path),
                    'content' => base64_encode((string) Storage::disk('public')->get($path)),
                ];
            }
        }

        return $items;
    }

    private function collectBrevoAttachments(?string $imagePath, ?string $brochurePath): array
    {
        $items = [];
        foreach ([$imagePath, $brochurePath] as $path) {
            if ($path && Storage::disk('public')->exists($path)) {
                $items[] = [
                    'name' => basename($path),
                    'content' => base64_encode((string) Storage::disk('public')->get($path)),
                ];
            }
        }

        return $items;
    }
}
