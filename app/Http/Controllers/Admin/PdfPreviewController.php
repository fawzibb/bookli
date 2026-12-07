<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PdfPreviewController extends Controller
{
    public function index(): View
    {
        $disk = Storage::disk('local');
        $previews = collect($disk->files('pdf-previews'))
            ->filter(fn (string $path) => str_ends_with($path, '.pdf') && Str::isUuid(basename($path, '.pdf')))
            ->map(fn (string $path) => [
                'id' => basename($path, '.pdf'),
                'name' => $disk->get($this->namePath(basename($path, '.pdf'))) ?? 'Unnamed PDF',
                'uploaded_at' => $disk->lastModified($path),
            ])
            ->sortByDesc('uploaded_at');

        return view('admin.pdf-previews.index', compact('previews'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:25600'],
        ]);

        $id = (string) Str::uuid();
        $storedPath = $request->file('pdf')->storeAs('pdf-previews', $id.'.pdf', 'local');

        if ($storedPath === false) {
            return back()->withErrors(['pdf' => 'Could not save the PDF. Please try again.']);
        }

        $disk = Storage::disk('local');
        $name = $request->file('pdf')->getClientOriginalName();
        if (! $disk->put($this->namePath($id), $name)) {
            $disk->delete($storedPath);

            return back()->withErrors(['pdf' => 'Could not save the file name. Please try again.']);
        }

        return to_route('admin.pdf-previews.index')->with('success', 'PDF uploaded successfully.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($this->path($id)), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        if (! $disk->put($this->namePath($id), $data['name'])) {
            return back()->withErrors(['name' => 'Could not update the file name. Please try again.']);
        }

        return to_route('admin.pdf-previews.index')->with('success', 'File name updated.');
    }

    public function replace(Request $request, string $id): RedirectResponse
    {
        $request->validate([
            'replacement_pdf' => ['required', 'file', 'mimes:pdf', 'max:25600'],
        ]);

        $disk = Storage::disk('local');
        $path = $this->path($id);
        abort_unless($disk->exists($path), 404);

        $temporaryPath = $request->file('replacement_pdf')
            ->storeAs('pdf-previews', Str::uuid().'.tmp', 'local');

        if ($temporaryPath === false) {
            return back()->withErrors(['replacement_pdf' => 'Could not save the replacement PDF. Please try again.']);
        }

        try {
            $replaced = Cache::store('file')->lock('pdf-preview:'.$id, 30)->get(function () use ($disk, $temporaryPath, $path) {
                abort_unless($disk->exists($path), 404);

                return $disk->move($temporaryPath, $path);
            });
        } finally {
            $disk->delete($temporaryPath);
        }

        if (! $replaced) {
            return back()->withErrors(['replacement_pdf' => 'Could not replace the PDF. Please try again.']);
        }

        return to_route('admin.pdf-previews.index')->with('success', 'PDF replaced. The preview link stayed the same.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $disk = Storage::disk('local');
        $deleted = Cache::store('file')->lock('pdf-preview:'.$id, 30)->get(function () use ($disk, $id) {
            abort_unless($disk->exists($this->path($id)), 404);

            if (! $disk->delete($this->path($id))) {
                return false;
            }

            $disk->delete($this->namePath($id));

            return true;
        });

        if (! $deleted) {
            return back()->withErrors(['delete' => 'Could not delete the PDF. Please try again.']);
        }

        return to_route('admin.pdf-previews.index')->with('success', 'PDF deleted.');
    }

    public function show(string $id): View
    {
        abort_unless(Storage::disk('local')->exists($this->path($id)), 404);

        return view('public.pdf-preview', compact('id'));
    }

    public function data(string $id): StreamedResponse
    {
        $response = $this->file($id);
        $response->headers->set('Content-Type', 'application/vnd.bookli.preview');
        $response->headers->remove('Content-Disposition');

        return $response;
    }

    public function file(string $id): StreamedResponse
    {
        $disk = Storage::disk('local');
        $path = $this->path($id);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, 'preview.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function namePath(string $id): string
    {
        return 'pdf-previews/'.$id.'.name';
    }

    private function path(string $id): string
    {
        return 'pdf-previews/'.$id.'.pdf';
    }
}
