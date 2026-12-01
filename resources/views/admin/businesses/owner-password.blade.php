<x-layouts.app>
    <x-slot name="title">Reset owner password</x-slot>

    <div class="topbar">
        <div>
            <h1 class="page-title">Reset owner password</h1>
            <p class="page-subtitle">{{ $business->name }}</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.businesses.index') }}">Businesses</a>
    </div>

    @if(session('success'))
        <p role="status">{{ session('success') }}</p>
    @endif
    @error('password')
        <p role="alert">{{ $message }}</p>
    @enderror

    @forelse($owners as $owner)
        <form class="card" method="POST" action="{{ route('admin.businesses.reset-owner-password', [$business, $owner]) }}" style="margin-bottom:16px;">
            @csrf
            @method('PATCH')
            <h2>{{ $owner->first_name }} {{ $owner->last_name }}</h2>
            <p dir="ltr">{{ $owner->phone }}</p>
            <div class="form-group">
                <label for="password-{{ $owner->id }}">New password (at least 8 characters)</label>
                <input class="input" id="password-{{ $owner->id }}" type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required>
            </div>
            <div class="form-group">
                <label for="confirm-{{ $owner->id }}">Confirm new password</label>
                <input class="input" id="confirm-{{ $owner->id }}" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" required>
            </div>
            <button class="btn" type="submit">Reset password</button>
        </form>
    @empty
        <p>This business has no owner account.</p>
    @endforelse
</x-layouts.app>
