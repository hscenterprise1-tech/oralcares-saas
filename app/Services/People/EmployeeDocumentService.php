<?php

namespace App\Services\People;

use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeDocument;
use App\Services\Security\Malware\ScannedUploadIntake;
use App\Services\Security\Malware\UploadRejectedException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Staff papers: scanned on the way in and kept on the private disk.
 */
class EmployeeDocumentService
{
    /** Scan and store one file, turning a refusal into a form error. */
    public static function admit(UploadedFile $file, string $directory, string $field): string
    {
        try {
            return app(ScannedUploadIntake::class)->admit($file, $directory)['path'];
        } catch (UploadRejectedException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    public function store(CompanyEmployee $employee, Request $request): CompanyEmployeeDocument
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(CompanyEmployeeDocument::CATEGORIES)],
            'expires_on' => ['nullable', 'date'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ]);

        $file = $request->file('file');

        return CompanyEmployeeDocument::create([
            'employee_id' => $employee->id,
            'title' => $validated['title'],
            'category' => $validated['category'],
            'expires_on' => $validated['expires_on'] ?? null,
            'file_path' => self::admit($file, "company/employee-documents/{$employee->id}", 'file'),
            'file_name' => $file->getClientOriginalName(),
            'file_size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public static function rows(CompanyEmployee $employee): array
    {
        return CompanyEmployeeDocument::where('employee_id', $employee->id)
            ->latest('id')
            ->get()
            ->map(fn (CompanyEmployeeDocument $document) => [
                'id' => $document->id,
                'title' => $document->title,
                'category' => $document->category,
                'file_name' => $document->file_name,
                'expires_on' => $document->expires_on?->toDateString(),
                'expired' => $document->expires_on !== null && $document->expires_on->copy()->endOfDay()->isPast(),
                'added' => CompanyEmployee::localDate($document->created_at),
            ])->all();
    }
}
