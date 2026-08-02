<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\AnnexTasks\TaskImportException;
use App\Services\AnnexTasks\TaskImportParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AnnexTaskImportController extends Controller
{
    public function __invoke(Request $request, Company $company, TaskImportParser $parser): JsonResponse
    {
        abort_unless($company->user_id === $request->user()->id, 404);
        abort_unless($company->annexTemplate()->exists(), 422);

        $request->validate([
            'tasks_file' => [
                'required_without:tasks_json',
                'nullable',
                'file',
                'max:'.config('annex.task_import.max_upload_kb'),
                'extensions:json,csv,xls,xlsx',
            ],
            'tasks_json' => [
                'required_without:tasks_file',
                'nullable',
                'string',
                'max:'.config('annex.task_import.max_json_characters'),
            ],
        ]);

        try {
            $tasks = $request->hasFile('tasks_file')
                ? $parser->parse($request->file('tasks_file'))
                : $parser->parseJsonText($request->string('tasks_json')->toString());
        } catch (TaskImportException $exception) {
            $field = $request->hasFile('tasks_file') ? 'tasks_file' : 'tasks_json';

            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }

        return response()->json([
            'tasks' => $tasks,
            'count' => count($tasks),
        ]);
    }
}
