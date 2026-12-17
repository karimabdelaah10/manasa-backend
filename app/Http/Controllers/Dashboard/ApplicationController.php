<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Registration\ReviewApplication;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Models\RegistrationRequest;
use App\Support\Phone;
use App\Models\RegistrationRequestFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    public function index(Request $request): View
    {
        $type = RequestType::tryFrom((string) $request->query('type'));
        $status = $request->query('status', 'open');
        $q = trim((string) $request->query('q'));

        $requests = RegistrationRequest::query()
            ->with('user')
            ->when($type, fn ($w) => $w->where('type', $type))
            ->when($status === 'open', fn ($w) => $w->whereIn('status', [RequestStatus::Pending, RequestStatus::NeedsInfo]))
            ->when($status !== 'open' && RequestStatus::tryFrom($status), fn ($w) => $w->where('status', $status))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('reference', 'like', "%$q%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%$q%")->orWhere('phone', 'like', '%'.Phone::searchTerm($q).'%'))))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('dashboard.applications.index', compact('requests', 'type', 'status', 'q'));
    }

    public function show(RegistrationRequest $application): View
    {
        $application->load(['user.children', 'files', 'reviewer']);

        return view('dashboard.applications.show', ['r' => $application]);
    }

    public function review(Request $request, RegistrationRequest $application, ReviewApplication $review): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'needs_info'])],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $review($application, $request->user(), RequestStatus::from($data['decision']), $data['note'] ?? null);

        return redirect()->route('dashboard.applications.show', $application)
            ->with('status', 'اتسجّل القرار: '.RequestStatus::from($data['decision'])->label());
    }

    /** recitations and ijazahs live on the private disk and are streamed to signed-in admins only */
    public function file(RegistrationRequest $application, RegistrationRequestFile $file): StreamedResponse
    {
        abort_unless($file->registration_request_id === $application->id, 404);

        return Storage::disk($file->disk)->response($file->path, $file->original_name);
    }
}
