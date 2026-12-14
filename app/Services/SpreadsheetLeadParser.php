<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Parses uploaded CSV, TSV, XLSX, and SpreadsheetML/HTML XLS files into normalized lead arrays.
 */
class SpreadsheetLeadParser
{
    private const HEADER_ALIASES = [
        'name' => ['name', 'full_name', 'fullname', 'student_name', 'student', 'lead_name', 'candidate'],
        'phone' => ['phone', 'mobile', 'phone_number', 'mobile_number', 'contact', 'whatsapp', 'tel'],
        'email' => ['email', 'email_address', 'mail'],
        'city' => ['city', 'location', 'state', 'place'],
        'course_interest' => ['course_interest', 'course', 'interested_course', 'program', 'subject', 'track'],
        'source' => ['source', 'lead_source', 'channel', 'origin'],
        'status' => ['status', 'call_status', 'lead_status', 'stage'],
        'assigned_name' => ['assigned_name', 'marketer', 'assigned_to', 'caller', 'counselor', 'agent'],
        'notes' => ['notes', 'note', 'remarks', 'comment', 'comments', 'feedback'],
    ];

    /**
     * @return array<int, array<string, string|null>>
     */
    public function parseUploadedFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'csv');
        $path = $file->getRealPath();

        if (! $path || ! is_file($path)) {
            throw ValidationException::withMessages(['file' => ['Uploaded spreadsheet could not be read.']]);
        }

        $rawRows = match ($ext) {
            'csv', 'txt' => $this->readCsvRows($path),
            'xlsx' => $this->readXlsxRows($path),
            'xls' => $this->readXlsTextOrXmlRows($path),
            default => throw ValidationException::withMessages([
                'file' => ["Unsupported file type '.{$ext}'. Upload a .csv or .xlsx file."],
            ]),
        };

        return $this->mapRowsToLeads($rawRows);
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readCsvRows(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false) {
            return [];
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            return [];
        }
        $delimiter = substr_count($firstLine, "\t") > substr_count($firstLine, ',') ? "\t" : ',';
        rewind($handle);

        $rows = [];
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($data === [null] || count(array_filter($data, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $rows[] = array_map(fn ($v) => trim((string) $v), $data);
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readXlsxRows(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['file' => ['PHP ZipArchive extension is required to read .xlsx files.']]);
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => ['Invalid or corrupted .xlsx archive.']]);
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sx = @simplexml_load_string($sharedXml);
            if ($sx !== false) {
                foreach ($sx->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $run) {
                            $text .= (string) $run->t;
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (str_starts_with($name, 'xl/worksheets/sheet') && str_ends_with($name, '.xml')) {
                    $sheetXml = $zip->getFromIndex($i);
                    break;
                }
            }
        }
        $zip->close();

        if ($sheetXml === false) {
            throw ValidationException::withMessages(['file' => ['No worksheet data found inside .xlsx file.']]);
        }

        $sheet = @simplexml_load_string($sheetXml);
        if ($sheet === false || ! isset($sheet->sheetData->row)) {
            return [];
        }

        $rows = [];
        foreach ($sheet->sheetData->row as $rowNode) {
            $rowValues = [];
            $maxCol = -1;
            foreach ($rowNode->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colIdx = $ref !== '' ? $this->columnRefToIndex($ref) : ($maxCol + 1);
                $maxCol = max($maxCol, $colIdx);
                $type = (string) ($cell['t'] ?? '');
                $val = '';
                if ($type === 's') {
                    $idx = (int) $cell->v;
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string) ($cell->is->t ?? '');
                } else {
                    $val = (string) ($cell->v ?? '');
                }
                $rowValues[$colIdx] = trim($val);
            }
            if ($maxCol >= 0) {
                $dense = [];
                for ($c = 0; $c <= $maxCol; $c++) {
                    $dense[] = $rowValues[$c] ?? '';
                }
                if (count(array_filter($dense, fn ($v) => $v !== '')) > 0) {
                    $rows[] = $dense;
                }
            }
        }

        return $rows;
    }

    /**
     * Supports SpreadsheetML 2003 XML, HTML table .xls exports, or TSV/CSV saved as .xls.
     *
     * @return array<int, array<int, string>>
     */
    private function readXlsTextOrXmlRows(string $path): array
    {
        $raw = file_get_contents($path) ?: '';
        if (str_starts_with($raw, "\xD0\xCF\x11\xE0")) {
            throw ValidationException::withMessages([
                'file' => ['Legacy binary Excel (.xls) is not supported directly. Please save as .xlsx or .csv in Excel and re-upload.'],
            ]);
        }

        if (stripos($raw, '<Workbook') !== false || stripos($raw, '<Row') !== false) {
            $xml = @simplexml_load_string($raw);
            if ($xml !== false) {
                $xml->registerXPathNamespace('ss', 'urn:schemas-microsoft-com:office:spreadsheet');
                $rowNodes = $xml->xpath('//ss:Row') ?: $xml->xpath('//Row') ?: [];
                $rows = [];
                foreach ($rowNodes as $r) {
                    $cells = [];
                    foreach ($r->children() as $cell) {
                        $cells[] = trim((string) ($cell->Data ?? $cell));
                    }
                    if (count(array_filter($cells, fn ($v) => $v !== '')) > 0) {
                        $rows[] = $cells;
                    }
                }
                return $rows;
            }
        }

        if (stripos($raw, '<table') !== false || stripos($raw, '<tr') !== false) {
            $dom = new \DOMDocument;
            @$dom->loadHTML($raw);
            $rows = [];
            foreach ($dom->getElementsByTagName('tr') as $tr) {
                $cells = [];
                foreach ($tr->childNodes as $cell) {
                    if (in_array(strtolower($cell->nodeName), ['th', 'td'], true)) {
                        $cells[] = trim(preg_replace('/\s+/', ' ', $cell->textContent) ?? '');
                    }
                }
                if (count(array_filter($cells, fn ($v) => $v !== '')) > 0) {
                    $rows[] = $cells;
                }
            }
            return $rows;
        }

        return $this->readCsvRows($path);
    }

    private function columnRefToIndex(string $cellRef): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($cellRef)) ?? '';
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    /**
     * @param  array<int, array<int, string>>  $rawRows
     * @return array<int, array<string, string|null>>
     */
    private function mapRowsToLeads(array $rawRows): array
    {
        if (count($rawRows) < 2) {
            return [];
        }

        $headers = array_map(fn ($h) => $this->normalizeHeader($h), $rawRows[0]);
        $colMap = [];
        foreach ($headers as $idx => $norm) {
            foreach (self::HEADER_ALIASES as $field => $aliases) {
                if (in_array($norm, $aliases, true) && ! isset($colMap[$field])) {
                    $colMap[$field] = $idx;
                }
            }
        }

        if (! isset($colMap['name']) && ! isset($colMap['phone']) && ! isset($colMap['email'])) {
            // Fallback to positional columns: Name, Phone, Email, Course, Source, Status, Marketer, Notes
            $colMap = [
                'name' => 0,
                'phone' => 1,
                'email' => 2,
                'course_interest' => 3,
                'source' => 4,
                'status' => 5,
                'assigned_name' => 6,
                'notes' => 7,
            ];
            $dataRows = $rawRows;
        } else {
            $dataRows = array_slice($rawRows, 1);
        }

        $leads = [];
        foreach ($dataRows as $row) {
            $record = [];
            foreach ($colMap as $field => $colIdx) {
                $val = isset($row[$colIdx]) ? trim($row[$colIdx]) : '';
                $record[$field] = $val !== '' ? $val : null;
            }
            if (! ($record['name'] ?? null) && ! ($record['phone'] ?? null) && ! ($record['email'] ?? null)) {
                continue;
            }
            $record['name'] = $record['name'] ?? ($record['phone'] ?? $record['email'] ?? 'Student Lead');
            $leads[] = $record;
        }

        return $leads;
    }

    private function normalizeHeader(string $header): string
    {
        $clean = strtolower(trim($header));
        $clean = preg_replace('/[^a-z0-9]+/', '_', $clean) ?? '';

        return trim($clean, '_');
    }
}
