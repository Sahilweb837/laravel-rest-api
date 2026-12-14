<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CrmLead;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CampaignDispatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CampaignController extends Controller
{
    public function __construct(private readonly CampaignDispatchService $campaigns) {}

    public function overview(): JsonResponse
    {
        $this->campaigns->ensureTables();

        $totalCampaigns = Campaign::query()->count();
        $activeAutomations = Campaign::query()->where('is_automation_enabled', true)->count();
        $sentMessages = (int) Campaign::query()->sum('sent_count');
        $failedMessages = (int) Campaign::query()->sum('failed_count');
        $crmLeadCount = CrmLead::query()->count();
        $studentCount = User::query()->where('role', User::ROLE_STUDENT)->where('status', 'active')->count();

        $settings = $this->campaigns->getChannelSettings();

        return response()->json([
            'data' => [
                'kpis' => [
                    'total_campaigns' => $totalCampaigns,
                    'active_automations' => $activeAutomations,
                    'sent_messages' => $sentMessages,
                    'failed_messages' => $failedMessages,
                    'crm_leads_count' => $crmLeadCount,
                    'students_count' => $studentCount,
                ],
                'settings' => $settings,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->campaigns->ensureTables();

        $rows = Campaign::query()
            ->with('creator:id,name')
            ->when($request->string('channel')->toString() !== '', fn ($q) => $q->where('channel', $request->string('channel')->toString()))
            ->when($request->string('trigger_type')->toString() !== '', fn ($q) => $q->where('trigger_type', $request->string('trigger_type')->toString()))
            ->latest()
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function uploadAsset(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx'],
            'kind' => ['nullable', Rule::in(['image', 'brochure'])],
        ]);

        $file = $request->file('file');
        $path = $file->store('uploads/campaigns', 'public');

        return response()->json([
            'message' => 'Asset uploaded successfully.',
            'data' => [
                'path' => $path,
                'url' => url("/api/v1/files/{$path}"),
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
            ],
        ], 201);
    }

    public function store(Request $request): JsonResponse
    {
        $this->campaigns->ensureTables();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'channel' => ['required', Rule::in(['email', 'whatsapp', 'both'])],
            'audience' => ['required', Rule::in(['crm_all', 'crm_status', 'students_all', 'all_contacts', 'custom'])],
            'audience_filter' => ['nullable', 'string', 'max:100'],
            'custom_recipients' => ['nullable', 'string', 'max:5000'],
            'subject' => ['nullable', 'string', 'max:240'],
            'body' => ['required', 'string', 'max:8000'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'brochure_path' => ['nullable', 'string', 'max:255'],
            'brochure_url' => ['nullable', 'string', 'max:500'],
            'trigger_type' => ['nullable', Rule::in(['manual', 'scheduled', 'auto_lead_created', 'auto_lead_interested'])],
            'is_automation_enabled' => ['nullable', 'boolean'],
            'scheduled_at' => ['nullable', 'date'],
            'send_now' => ['nullable', 'boolean'],
        ]);

        $trigger = $validated['trigger_type'] ?? 'manual';
        $isAutomation = in_array($trigger, ['auto_lead_created', 'auto_lead_interested'], true)
            ? (bool) ($validated['is_automation_enabled'] ?? true)
            : false;

        $status = 'draft';
        if ($isAutomation) {
            $status = 'active';
        } elseif ($trigger === 'scheduled' && ! empty($validated['scheduled_at'])) {
            $status = 'scheduled';
        }

        $campaign = Campaign::query()->create([
            'name' => $validated['name'],
            'channel' => $validated['channel'],
            'audience' => $validated['audience'],
            'audience_filter' => $validated['audience_filter'] ?? null,
            'custom_recipients' => $validated['custom_recipients'] ?? null,
            'subject' => $validated['subject'] ?? null,
            'body' => $validated['body'],
            'image_path' => $validated['image_path'] ?? null,
            'image_url' => $validated['image_url'] ?? null,
            'brochure_path' => $validated['brochure_path'] ?? null,
            'brochure_url' => $validated['brochure_url'] ?? null,
            'status' => $status,
            'trigger_type' => $trigger,
            'is_automation_enabled' => $isAutomation,
            'scheduled_at' => $validated['scheduled_at'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        AuditLogger::log('campaign.created', "Created campaign '{$campaign->name}'", $campaign, null, null, $request->user()->id, $request);

        if ($request->boolean('send_now') && $trigger === 'manual') {
            $campaign = $this->campaigns->dispatchCampaign($campaign);

            return response()->json([
                'message' => "Campaign dispatched: {$campaign->sent_count} sent, {$campaign->failed_count} failed.",
                'data' => $campaign,
            ], 201);
        }

        return response()->json([
            'message' => $isAutomation ? 'Automation rule saved and activated.' : 'Campaign saved.',
            'data' => $campaign,
        ], 201);
    }

    public function sendNow(Request $request, int $id): JsonResponse
    {
        $this->campaigns->ensureTables();
        $campaign = Campaign::query()->findOrFail($id);

        $updated = $this->campaigns->dispatchCampaign($campaign);

        AuditLogger::log('campaign.sent', "Dispatched campaign '{$campaign->name}'", $campaign, null, null, $request->user()->id, $request);

        return response()->json([
            'message' => "Dispatched {$updated->sent_count} message(s), {$updated->failed_count} failed.",
            'data' => $updated,
        ]);
    }

    public function toggleAutomation(Request $request, int $id): JsonResponse
    {
        $this->campaigns->ensureTables();
        $campaign = Campaign::query()->findOrFail($id);

        $enabled = ! $campaign->is_automation_enabled;
        $campaign->update([
            'is_automation_enabled' => $enabled,
            'status' => $enabled ? 'active' : 'paused',
        ]);

        return response()->json([
            'message' => $enabled ? 'Automation enabled.' : 'Automation paused.',
            'data' => $campaign->fresh(),
        ]);
    }

    public function recipients(int $id): JsonResponse
    {
        $this->campaigns->ensureTables();
        $campaign = Campaign::query()->findOrFail($id);
        $logs = CampaignRecipient::query()
            ->where('campaign_id', $campaign->id)
            ->latest()
            ->limit(250)
            ->get();

        return response()->json(['data' => $logs, 'campaign' => $campaign]);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->campaigns->ensureTables();
        $campaign = Campaign::query()->findOrFail($id);

        if ($campaign->image_path && Storage::disk('public')->exists($campaign->image_path)) {
            Storage::disk('public')->delete($campaign->image_path);
        }
        if ($campaign->brochure_path && Storage::disk('public')->exists($campaign->brochure_path)) {
            Storage::disk('public')->delete($campaign->brochure_path);
        }
        $campaign->delete();

        return response()->json(['message' => 'Campaign deleted.']);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => $this->campaigns->getChannelSettings()]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'channel' => ['required', Rule::in(['email', 'whatsapp'])],
            'provider' => ['required', 'string', 'max:40'],
            'activate' => ['nullable', 'boolean'],
            'config' => ['required', 'array'],
        ]);

        if ($validated['channel'] === 'email' && ! in_array($validated['provider'], CampaignDispatchService::EMAIL_PROVIDERS, true)) {
            return response()->json(['message' => 'Unsupported email provider.'], 422);
        }
        if ($validated['channel'] === 'whatsapp' && ! in_array($validated['provider'], CampaignDispatchService::WHATSAPP_PROVIDERS, true)) {
            return response()->json(['message' => 'Unsupported WhatsApp provider.'], 422);
        }

        $this->campaigns->saveChannelConfig(
            $validated['channel'],
            $validated['provider'],
            $validated['config'],
            (bool) ($validated['activate'] ?? true),
            $request->user()->id
        );

        AuditLogger::log(
            'campaign.settings_updated',
            "Configured {$validated['channel']} provider ({$validated['provider']})",
            null,
            null,
            null,
            $request->user()->id,
            $request
        );

        return response()->json([
            'message' => ucfirst($validated['channel'])." provider '{$validated['provider']}' saved & activated.",
            'data' => $this->campaigns->getChannelSettings(),
        ]);
    }

    public function testEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to_email' => ['required', 'email'],
            'subject' => ['nullable', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $result = $this->campaigns->testEmail(
                $validated['to_email'],
                $validated['subject'] ?? null,
                $validated['message'] ?? null
            );

            return response()->json([
                'message' => "Test email dispatched via {$result['provider']} to {$result['to']}.",
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function testWhatsApp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $result = $this->campaigns->testWhatsApp($validated['phone'], $validated['message'] ?? null);

            return response()->json([
                'message' => $result['status'] === 'manual_link'
                    ? 'Generated WhatsApp 1-click link (wa.me mode).'
                    : "WhatsApp test dispatched via {$result['provider']}.",
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
