<?php

namespace App\Services\AnnexTasks;

use Illuminate\Http\UploadedFile;
use JsonException;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TaskImportParser
{
    /** @var array<int, string> */
    private const HEADERS = ['task', 'tasks', 'description', 'title', 'sarcina', 'sarcini', 'descriere', 'activitate', 'activitati', 'activități'];

    /** @return array<int, string> */
    public function parse(UploadedFile $file): array
    {
        $extension = mb_strtolower($file->getClientOriginalExtension());

        $tasks = match ($extension) {
            'json' => $this->parseJson($file->getRealPath()),
            'csv' => $this->parseSpreadsheet($file->getRealPath(), new Csv),
            'xls' => $this->parseSpreadsheet($file->getRealPath(), new Xls),
            'xlsx' => $this->parseSpreadsheet($file->getRealPath(), new Xlsx),
            default => throw new TaskImportException('Choose a JSON, CSV, XLS, or XLSX file.'),
        };

        return $this->validateTasks($tasks);
    }

    /** @return array<int, string> */
    public function parseJsonText(string $json): array
    {
        return $this->validateTasks($this->decodeJson($json));
    }

    /** @return array<int, mixed> */
    private function parseJson(string $path): array
    {
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new TaskImportException('The JSON file could not be read.');
        }

        return $this->decodeJson($contents);
    }

    /** @return array<int, mixed> */
    private function decodeJson(string $contents): array
    {
        try {
            $data = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new TaskImportException('The JSON file is invalid.');
        }

        if (is_array($data) && ! array_is_list($data) && isset($data['tasks']) && is_array($data['tasks'])) {
            $data = $data['tasks'];
        }

        if (! is_array($data) || ! array_is_list($data)) {
            throw new TaskImportException('JSON must be an array of task strings or an object containing a tasks array.');
        }

        return array_map(function (mixed $item): mixed {
            if (! is_array($item)) {
                return $item;
            }

            foreach (self::HEADERS as $key) {
                if (array_key_exists($key, $item)) {
                    return $item[$key];
                }
            }

            return null;
        }, $data);
    }

    /** @return array<int, mixed> */
    private function parseSpreadsheet(string $path, Csv|Xls|Xlsx $reader): array
    {
        $reader->setReadDataOnly(true);

        if ($reader instanceof Csv) {
            $reader->setDelimiter($this->detectDelimiter($path));
        }

        try {
            $spreadsheet = $reader->load($path);
        } catch (\Throwable) {
            throw new TaskImportException('The spreadsheet could not be read. Check that the file is a valid CSV or Excel workbook.');
        }

        try {
            return $this->tasksFromWorksheet($spreadsheet->getActiveSheet());
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /** @return array<int, mixed> */
    private function tasksFromWorksheet(Worksheet $worksheet): array
    {
        $rows = $worksheet->toArray(null, true, true, false);
        $taskColumn = $this->detectTaskColumn($rows);
        $tasks = [];
        $firstValueFound = false;

        foreach ($rows as $row) {
            $value = $row[$taskColumn] ?? null;

            if ($value === null || (is_string($value) && trim($value) === '')) {
                continue;
            }

            if (! $firstValueFound && $this->isHeader($value)) {
                $firstValueFound = true;

                continue;
            }

            $firstValueFound = true;
            $tasks[] = $value;
        }

        return $tasks;
    }

    /** @param array<int, array<int, mixed>> $rows */
    private function detectTaskColumn(array $rows): int
    {
        foreach ($rows as $row) {
            foreach ($row as $column => $value) {
                if ($this->isHeader($value)) {
                    return $column;
                }
            }

            if (collect($row)->contains(fn (mixed $value): bool => filled($value))) {
                break;
            }
        }

        $scores = [];

        foreach ($rows as $row) {
            foreach ($row as $column => $value) {
                if (is_string($value) && trim($value) !== '' && ! is_numeric(trim($value))) {
                    $scores[$column] = ($scores[$column] ?? 0) + 1;
                }
            }
        }

        if ($scores === []) {
            return 0;
        }

        arsort($scores);

        return (int) array_key_first($scores);
    }

    private function isHeader(mixed $value): bool
    {
        return is_string($value) && in_array(mb_strtolower(trim($value)), self::HEADERS, true);
    }

    private function detectDelimiter(string $path): string
    {
        $handle = fopen($path, 'rb');
        $line = $handle !== false ? fgets($handle) : false;

        if (is_resource($handle)) {
            fclose($handle);
        }

        if (! is_string($line)) {
            return ',';
        }

        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /** @param array<int, mixed> $values
     * @return array<int, string>
     */
    private function validateTasks(array $values): array
    {
        $tasks = collect($values)
            ->filter(fn (mixed $value): bool => $value !== null && (! is_string($value) || trim($value) !== ''))
            ->map(function (mixed $value): string {
                if (! is_scalar($value)) {
                    throw new TaskImportException('Every imported task must be a text value.');
                }

                $task = trim((string) $value);

                if (mb_strlen($task) > 500) {
                    throw new TaskImportException('Each task must contain no more than 500 characters.');
                }

                return $task;
            })
            ->values()
            ->all();

        if ($tasks === []) {
            throw new TaskImportException('No tasks were found in the uploaded file.');
        }

        if (count($tasks) > config('annex.task_import.max_tasks')) {
            throw new TaskImportException('The file contains more than '.config('annex.task_import.max_tasks').' tasks.');
        }

        return $tasks;
    }
}
