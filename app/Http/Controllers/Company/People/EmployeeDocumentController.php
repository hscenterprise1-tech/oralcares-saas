<?php

namespace App\Http\Controllers\Company\People;

use App\Http\Controllers\Controller;
use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeDocument;
use App\Services\People\EmployeeDocumentService;
use App\Support\PeopleScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff papers are private: the person they belong to, or whoever manages
 * employees. Reading the employee directory is not enough.
 */
class EmployeeDocumentController extends Controller
{
    public function store(Request $request, CompanyEmployee $employee, EmployeeDocumentService $documents): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $documents->store($employee, $request);

        return back()->with('success', 'Document added.');
    }

    public function download(Request $request, CompanyEmployeeDocument $document): StreamedResponse
    {
        $self = PeopleScope::employeeFor($request->user());

        abort_unless(
            ($self && (int) $self->id === (int) $document->employee_id) || $request->user()->can('manage-employees'),
            403,
        );
        abort_unless(Storage::disk('private')->exists($document->file_path), 404);

        return Storage::disk('private')->download($document->file_path, $document->file_name);
    }

    public function destroy(CompanyEmployeeDocument $document): RedirectResponse
    {
        Gate::authorize('manage-employees');

        Storage::disk('private')->delete($document->file_path);
        $document->delete();

        return back()->with('success', 'Document removed.');
    }
}
