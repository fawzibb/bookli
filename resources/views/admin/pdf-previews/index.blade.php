<x-layouts.app>
<x-slot name="title">PDF Previews</x-slot>

<x-slot name="sidebar">
<div class="brand">Bookli</div>
<p>Super Admin</p>

<a class="nav-link" href="{{ route('admin.dashboard') }}">Dashboard</a>
<a class="nav-link" href="{{ route('admin.businesses.index') }}">Businesses</a>
@include('admin.partials.pos-nav')
<a class="nav-link" href="{{ route('admin.codes.index') }}">Activation Codes</a>
<a class="nav-link" href="{{ route('admin.codes.usage') }}">Code Usage</a>
<a class="nav-link" href="{{ route('admin.admins.index') }}">Admins</a>
<a class="nav-link" href="{{ route('admin.business-types.index') }}">Business Types</a>
<a class="nav-link" href="{{ route('admin.settings.index') }}">Settings</a>

<a class="nav-link" href="{{ route('admin.menu-import.index') }}">
    Import Menu
</a>

<form method="POST" action="{{ route('admin.logout') }}" style="margin-top:18px;">
    @csrf
    <button class="btn" style="width:100%;">Logout</button>
</form>
</x-slot>

<div class="card">
    <h1 class="page-title">PDF Previews</h1>
    <p class="page-subtitle">Upload a PDF up to 25 MB. Anyone with the preview link can open it.</p>

    <form method="POST" action="{{ route('admin.pdf-previews.store') }}" enctype="multipart/form-data">
        @csrf
        <label for="pdf">PDF file</label>
        <input id="pdf" name="pdf" type="file" accept=".pdf,application/pdf" required>
        <button class="btn" type="submit">Upload PDF</button>
        @error('pdf')
            <p class="alert alert-danger" role="alert">{{ $message }}</p>
        @enderror
    </form>

    @if (session('success'))
        <p class="alert alert-success" role="status">{{ session('success') }}</p>
    @endif
</div>

<div class="card" style="margin-top:20px;">
    <h2>Uploaded PDFs</h2>
    @foreach (['name', 'replacement_pdf', 'delete'] as $field)
        @error($field)
            <p class="alert alert-danger" role="alert">{{ $message }}</p>
        @enderror
    @endforeach
    @forelse ($previews as $preview)
        @php($url = route('pdf-preview.show', $preview['id']))
        <div style="margin-bottom:16px;">
            <label for="preview-{{ $preview['id'] }}">
                <strong dir="auto">{{ $preview['name'] }}</strong>
            </label>
            <input id="preview-{{ $preview['id'] }}" type="url" value="{{ $url }}" readonly dir="ltr" onclick="this.select()">
            <div style="display:flex;flex-wrap:wrap;align-items:flex-start;gap:8px;">
                <a class="btn" href="{{ $url }}" target="_blank" rel="noopener">Open preview</a>
                <details>
                    <summary class="btn">Edit</summary>
                    <form method="POST" action="{{ route('admin.pdf-previews.update', $preview['id']) }}">
                        @csrf
                        @method('PATCH')
                        <label for="name-{{ $preview['id'] }}">File name</label>
                        <input id="name-{{ $preview['id'] }}" name="name" value="{{ $preview['name'] }}" required maxlength="255" dir="auto">
                        <button class="btn" type="submit">Save name</button>
                    </form>
                    <form method="POST" action="{{ route('admin.pdf-previews.replace', $preview['id']) }}" enctype="multipart/form-data" style="margin-top:12px;">
                        @csrf
                        @method('PATCH')
                        <label for="replace-{{ $preview['id'] }}">Replacement PDF</label>
                        <input id="replace-{{ $preview['id'] }}" name="replacement_pdf" type="file" accept=".pdf,application/pdf" required>
                        <button class="btn" type="submit">Replace PDF</button>
                    </form>
                </details>
                <form method="POST" action="{{ route('admin.pdf-previews.destroy', $preview['id']) }}" onsubmit="return confirm('Delete this PDF and disable its preview link?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn" type="submit">Delete</button>
                </form>
            </div>
        </div>
    @empty
        <p class="page-subtitle">No PDFs uploaded yet.</p>
    @endforelse
</div>
</x-layouts.app>
