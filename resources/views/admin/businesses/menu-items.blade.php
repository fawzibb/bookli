<x-layouts.app>
    <x-slot name="title">Manage menu items</x-slot>

    <div class="topbar">
        <div>
            <h1 class="page-title">Manage menu items</h1>
            <p class="page-subtitle">{{ $business->name }}</p>
        </div>
        <a class="btn btn-light" href="{{ route('admin.businesses.index') }}">Businesses</a>
    </div>

    @if(session('success'))
        <p role="status">{{ session('success') }}</p>
    @endif
    @if($errors->any())
        <ul role="alert">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @forelse($items as $item)
        <details class="card" style="margin-bottom:12px;">
            <summary style="cursor:pointer;">
                <strong>{{ $item->name }}</strong>
                <span>{{ $item->category?->name }}</span>
                <bdi>{{ $currency }} {{ $item->pos_unit_uuid ? $item->pos_retail_price : $item->price }}</bdi>
            </summary>
            @if($item->image)
                <img src="{{ Storage::disk('s3')->url($item->image) }}" alt="{{ $item->name }}" width="120" loading="lazy" style="margin-top:12px;border-radius:8px;">
            @endif
            @if($item->pos_unit_uuid)
                <p>This item is managed through the POS.</p>
            @else
                <form method="POST" action="{{ route('admin.businesses.menu-items.update', [$business, $item]) }}" enctype="multipart/form-data" style="margin-top:12px;">
                    @csrf
                    @method('PATCH')
                    <div class="form-group">
                        <label for="name-{{ $item->id }}">Name</label>
                        <input class="input" id="name-{{ $item->id }}" name="name" value="{{ $item->name }}" maxlength="255" required>
                    </div>
                    <div class="form-group">
                        <label for="category-{{ $item->id }}">Category</label>
                        <select class="select" id="category-{{ $item->id }}" name="category_id" required>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected($item->category_id == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="price-{{ $item->id }}">Price ({{ $currency }})</label>
                        <input class="input" id="price-{{ $item->id }}" type="number" name="price" value="{{ $item->price }}" min="0" step="any" required>
                    </div>
                    <div class="form-group">
                        <label for="description-{{ $item->id }}">Description</label>
                        <textarea class="textarea" id="description-{{ $item->id }}" name="description">{{ $item->description }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="image-{{ $item->id }}">Change image</label>
                        <input class="input" id="image-{{ $item->id }}" type="file" name="image" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="form-group">
                        <label><input type="checkbox" name="is_available" value="1" @checked($item->is_available)> Available</label>
                    </div>
                    <button class="btn" type="submit">Save item</button>
                </form>
            @endif
        </details>
    @empty
        <p>This business has no menu items.</p>
    @endforelse

    @if($items->hasPages())
        @php($arabic = app()->getLocale() === 'ar')
        <nav aria-label="{{ $arabic ? 'صفحات الأصناف' : 'Menu item pages' }}"
             style="display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:12px;margin:20px 0;">
            @if($items->previousPageUrl())
                <a class="btn btn-light" rel="prev" href="{{ $items->previousPageUrl() }}">{{ $arabic ? 'السابق →' : '← Previous' }}</a>
            @endif

            <span aria-current="page">
                {{ $arabic ? 'صفحة' : 'Page' }} {{ $items->currentPage() }} / {{ $items->lastPage() }}
            </span>

            @if($items->nextPageUrl())
                <a class="btn btn-light" rel="next" href="{{ $items->nextPageUrl() }}">{{ $arabic ? '← التالي' : 'Next →' }}</a>
            @endif
        </nav>
    @endif
</x-layouts.app>
