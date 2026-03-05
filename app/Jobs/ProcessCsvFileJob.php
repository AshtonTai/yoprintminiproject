<?php

namespace App\Jobs;

use App\Models\FileUpload;
use App\Models\InventoryItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessCsvFileJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    public function __construct(public int $uploadId)
    {
    }

    public function handle(): void
    {
        $upload = FileUpload::find($this->uploadId);

        if (!$upload) {
            Log::error("ProcessCsvFileJob: Upload #{$this->uploadId} not found");
            return;
        }

        $upload->markAsProcessing();
        $this->broadcastStatus($upload);

        try {
            $filePath = $upload->file_path;

            if (!Storage::disk('public')->exists($filePath)) {
                throw new \Exception("File not found: {$filePath}");
            }

            $content = Storage::disk('public')->get($filePath);

            $content = $this->cleanUtf8($content);

            $rows = $this->parseCsv($content);

            if (empty($rows)) {
                throw new \Exception("CSV file is empty or could not be parsed");
            }

            $headers = array_map('trim', array_shift($rows));

            Log::info("CSV Headers: " . json_encode($headers));

            $headerMap = $this->buildHeaderMap($headers);

            $processedCount = 0;
            $errorCount = 0;

            foreach ($rows as $index => $row) {
                if (empty(array_filter($row))) {
                    continue;
                }

                $data = array_combine($headers, array_map('trim', $row));

                if ($index === 0) {
                    Log::info("First data row sample: " . json_encode(array_slice($data, 0, 3)));
                }

                try {
                    $mappedData = $this->mapCsvToDatabase($data, $headerMap, $upload->id);

                    InventoryItem::updateOrCreate(
                        ['unique_key' => $mappedData['unique_key']],
                        [
                            'product_title' => $mappedData['product_title'],
                            'product_description' => $mappedData['product_description'],
                            'style_number' => $mappedData['style_number'],
                            'sanmar_mainframe_color' => $mappedData['sanmar_mainframe_color'],
                            'size' => $mappedData['size'],
                            'color_name' => $mappedData['color_name'],
                            'piece_price' => $mappedData['piece_price'],
                            'file_upload_id' => $mappedData['file_upload_id'],
                        ]
                    );

                    $processedCount++;

                } catch (\Exception $e) {
                    Log::warning("Row #" . ($index + 2) . " failed: " . $e->getMessage(), [
                        'data' => array_slice($data, 0, 3)
                    ]);
                    $errorCount++;
                }
            }

            $upload->markAsCompleted();
            $this->broadcastStatus($upload);

            Log::info("Upload #{$upload->id} completed: {$processedCount} rows processed, {$errorCount} errors");

        } catch (Throwable $e) {
            Log::error("ProcessCsvFileJob failed for upload #{$this->uploadId}", [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $upload->markAsFailed();
            $this->broadcastStatus($upload);

            throw $e;
        }
    }

    private function buildHeaderMap(array $headers): array
    {
        $map = [];

        foreach ($headers as $header) {
            $clean = strtoupper(trim($header));

            // Map CSV header variations to our standard keys
            $map[$clean] = match ($clean) {
                'UNIQUE_KEY' => 'unique_key',
                'PRODUCT_TITLE', 'TITLE', 'NAME' => 'product_title',
                'PRODUCT_DESCRIPTION', 'DESCRIPTION', 'DESC' => 'product_description',
                'STYLE#', 'STYLE_NUMBER', 'STYLE-NUMBER', 'STYLE' => 'style_number',
                'SANMAR_MAINFRAME_COLOR', 'MAINFRAME_COLOR', 'COLOR' => 'sanmar_mainframe_color',
                'SIZE' => 'size',
                'COLOR_NAME', 'COLORNAME' => 'color_name',
                'PIECE_PRICE', 'PRICE', 'UNIT_PRICE' => 'piece_price',
                default => null,
            };
        }

        return array_filter($map);
    }

    private function mapCsvToDatabase(array $data, array $headerMap, int $fileUploadId): array
    {
        $get = function ($csvHeader) use ($data, $headerMap) {
            $mappedKey = $headerMap[strtoupper($csvHeader)] ?? null;
            if (!$mappedKey) return null;

            foreach ($headerMap as $original => $mapped) {
                if ($mapped === $mappedKey && isset($data[$original])) {
                    return $data[$original];
                }
            }
            return null;
        };

        return [
            'unique_key' => $get('UNIQUE_KEY'),
            'product_title' => $get('PRODUCT_TITLE'),
            'product_description' => $get('PRODUCT_DESCRIPTION'),
            'style_number' => $get('STYLE#'),
            'sanmar_mainframe_color' => $get('SANMAR_MAINFRAME_COLOR'),
            'size' => $get('SIZE'),
            'color_name' => $get('COLOR_NAME'),
            'piece_price' => $this->parsePrice($get('PIECE_PRICE')),
            'file_upload_id' => $fileUploadId,
        ];
    }

    private function parsePrice($value): ?float
    {
        if (empty($value) || $value === '0') {
            return null;
        }

        $clean = preg_replace('/[^0-9.,]/', '', (string) $value);

        if (substr_count($clean, ',') === 1 && substr_count($clean, '.') === 0) {
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }

        $price = filter_var($clean, FILTER_VALIDATE_FLOAT);
        return $price !== false ? round($price, 2) : null;
    }


    private function cleanUtf8(string $content): string
    {
        // Detect and convert encoding
        $encoding = mb_detect_encoding($content, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true);

        if ($encoding && $encoding !== 'UTF-8') {
            $content = mb_convert_encoding($content, 'UTF-8', $encoding);
        }

        $bom = pack('H*', 'EFBBBF');
        $content = preg_replace("/^$bom/", '', $content);

        // Remove any remaining invalid UTF-8 characters
        return mb_convert_encoding($content, 'UTF-8', 'UTF-8');
    }

    private function parseCsv(string $content): array
    {
        $rows = [];
        $lines = explode("\n", str_replace("\r\n", "\n", $content));

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            $rows[] = str_getcsv($line);
        }

        return $rows;
    }

    private function broadcastStatus(FileUpload $upload): void
    {
        if (config('broadcasting.default') === 'null') {
            return; // Skip if broadcasting disabled
        }

        try {
            broadcast(new \App\Events\FileUploadStatusChanged($upload));
        } catch (\Exception $e) {
            Log::warning("Failed to broadcast status for upload #{$upload->id}: " . $e->getMessage());
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error("ProcessCsvFileJob permanently failed for upload #{$this->uploadId}", [
            'error' => $exception->getMessage(),
        ]);

        $upload = FileUpload::find($this->uploadId);
        if ($upload && $upload->status !== 'failed') {
            $upload->markAsFailed();
            $this->broadcastStatus($upload);
        }
    }
}
