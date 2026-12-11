<x-layouts.app>
<x-slot name="title">Menu Items</x-slot>

<x-slot name="sidebar">
<div class="brand">Bookli</div>
<p>Owner Panel</p>

<a class="nav-link" href="{{ route('dashboard') }}">{{ __('messages.dashboard') }}</a>
<a class="nav-link" href="{{ route('owner.categories.index') }}">{{ __('messages.categories') }}</a>
<a class="nav-link active" href="{{ route('owner.menu_items.index') }}">{{ __('messages.menu_items') }}</a>
<a class="nav-link" href="{{ route('owner.orders.index') }}">{{ __('messages.orders') }}</a>
<a class="nav-link" href="{{ route('owner.schedules.index') }}">{{ __('messages.opening_hours') }}</a>
<a class="nav-link" href="{{ route('owner.qrcode') }}">{{ __('messages.qr_code') }}</a>
<a class="nav-link" href="{{ route('owner.subscription.index') }}">{{ __('messages.subscription') }}</a>
<a class="nav-link" href="{{ route('owner.public-page.index') }}">{{ __('messages.public_page_design') }}</a>
<a class="nav-link" href="{{ route('owner.settings.index') }}">{{ __('messages.settings') }}</a>
@include('owner.partials.reports-nav')
        <form method="POST" action="{{ route('logout') }}" style="margin-top:18px;">
    @csrf
    <button class="btn" style="width:100%;">{{ __('messages.logout') }}</button>
</form>
</x-slot>

<div class="topbar">
    <div>
        <h1 class="page-title">{{ __('messages.menu_items') }}</h1>
        @if($isOwner && ($catalog || $managePosProducts))
            <p id="pos-connection" class="page-subtitle" role="status">{{ __('pos_prices.' . (($posOnline || $creationOnline) ? 'connection_online' : 'connection_offline')) }}</p>
        @else
            <p class="page-subtitle">{{ __('messages.menu_items_page_desc') }}</p>
        @endif
    </div>
</div>

<div class="grid">

    @if($catalog || $hasPosCatalog)
        <div class="card">
            @if($managePosProducts)
                <h3>{{ __('pos_prices.create_pos_product') }}</h3>
                @if($errors->has('new_product') || $errors->has('name') || $errors->has('category_id'))
                    <p role="alert">{{ $errors->first('new_product') ?: ($errors->first('name') ?: $errors->first('category_id')) }}</p>
                @endif
                <form method="POST" action="{{ route('owner.pos_prices.create-product') }}">
                    @csrf
                    <input type="hidden" name="request_uuid" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <div class="form-group">
                        <label class="label" for="new-pos-name">{{ __('messages.item_name') }}</label>
                        <input id="new-pos-name" class="input" name="name" maxlength="255" value="{{ old('name') }}" required>
                    </div>
                    <div class="form-group">
                        <label class="label" for="new-pos-category">{{ __('messages.category') }}</label>
                        <select id="new-pos-category" class="select" name="category_id">
                            <option value="">{{ __('pos_prices.other_category') }}</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="label" for="new-pos-price">{{ __('messages.price') }} ({{ $catalog?->currency ?? 'USD' }})</label>
                        <input id="new-pos-price" class="input" type="number" min="0" max="99999999" step="0.0001"
                               name="price" value="{{ old('price') }}" required>
                    </div>
                    <button class="btn" type="submit" data-pos-creation-save @disabled(!$creationOnline)>{{ __('messages.create_item') }}</button>
                </form>
                @if($creationRequests->isNotEmpty())
                    <ul>
                    @foreach($creationRequests as $creation)
                        <li>{{ $creation->name }} · <span data-pos-creation-status="{{ $creation->request_uuid }}">{{ __('pos_prices.' . (in_array($creation->status, ['queued','delivered'], true) ? 'creation_pending' : 'creation_' . $creation->status)) }}</span></li>
                    @endforeach
                    </ul>
                @endif
            @endif
            @if($catalog)
            <h3>{{ __('pos_prices.heading') }}</h3>
            @if($isOwner)
                @if($errors->has('price'))
                    <p role="alert">{{ $errors->first('price') }}</p>
                @endif
            @endif
            @endif
        </div>
    @else
    <div class="card">
        <h3>{{ __('messages.add_item') }}</h3>

        <form data-menu-item-create method="POST" action="{{ route('owner.menu_items.store') }}" enctype="multipart/form-data">
            @csrf

            <div class="form-group">
                <label class="label">{{ __('messages.category') }}</label>

                <select class="select" name="category_id" required>
                    <option value="">{{ __('messages.select_category') }}</option>

                    @foreach($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label class="label">{{ __('messages.item_name') }}</label>
                <input class="input" type="text" name="name" required>
            </div>

            <div class="form-group">
                <label class="label">{{ __('messages.price') }}</label>
                <input class="input" type="number" step="0.01" name="price" required>
            </div>

            <div class="form-group">
                <label class="label">{{ __('messages.description') }}</label>
                <textarea class="textarea" name="description"></textarea>
            </div>
            <div class="form-group">
                <label class="label">Image</label>
                <input class="input" type="file" name="image" accept="image/*">
            </div>

            <button class="btn" type="submit">{{ __('messages.create_item') }}</button>
            <p data-image-upload-status role="status">{{ $errors->first('image') }}</p>
        </form>
    </div>

    @endif

    <div class="card">
        <h3>{{ __('messages.existing_items') }}</h3>

        @forelse($items as $item)

            <div style="border:1px solid #e5e7eb;padding:14px;border-radius:12px;margin-bottom:12px;">

                @if($item->pos_unit_uuid || $catalog)
                    <strong>{{ $item->name }}</strong>
                    @if($item->pos_published && $managePosProducts)
                        @php
                            $change = $priceChanges[$item->id] ?? null;
                            $pending = in_array($change?->status, ['queued', 'delivered'], true);
                        @endphp
                        <p>{{ __('pos_prices.current_price') }} · {{ $item->pos_retail_price }} {{ $catalog?->currency ?? 'USD' }}</p>
                        @if($change)
                            <p role="status">{{ __($pending ? 'pos_prices.pending' : 'pos_prices.' . $change->status) }}
                               @if($pending) ({{ $change->new_price }} {{ $catalog?->currency ?? 'USD' }}) @endif
                            </p>
                        @endif
                        @unless($pending)
                        <form method="POST" action="{{ route('owner.pos_prices.request', $item) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="expected_price" value="{{ $item->pos_retail_price }}">
                            <label class="label" for="pos-price-{{ $item->id }}">{{ __('pos_prices.new_price') }}</label>
                            <input class="input" type="number" id="pos-price-{{ $item->id }}" name="price"
                                   min="0" max="99999999" step="0.0001" value="{{ $item->pos_retail_price }}" required>
                            <button class="btn" type="submit" data-pos-price-save @disabled(!$posOnline)>{{ __('messages.update') }}</button>
                        </form>
                        @endunless
                    @endif
                @else
                <form id="edit-item-{{ $item->id }}" data-menu-item-edit method="POST"
                      action="{{ route('owner.menu_items.update', $item) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PATCH')

                    <div class="form-group">
                        <select class="select" name="category_id" required>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ $item->category_id == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group">
                        <input class="input" type="text" name="name" value="{{ $item->name }}" required>
                    </div>

                    <div class="form-group">
                        <input class="input" type="number" step="0.01" name="price" value="{{ $item->price }}" required>
                    </div>

                    <div class="form-group">
                        <textarea class="textarea" name="description">{{ $item->description }}</textarea>
                    </div>
                    <div data-menu-item-preview @if(!$item->image) hidden @endif style="margin-bottom:10px;">
                        <img @if($item->image) src="{{ Storage::disk('s3')->url($item->image) }}" @endif
                             alt="{{ $item->name }}"
                             style="width:120px;height:90px;object-fit:cover;border-radius:10px;">
                    </div>

                    <div class="form-group">
                        <label class="label">Change Image</label>
                        <input class="input" type="file" name="image" accept="image/*">
                    </div>

                    <label>
                        <input type="checkbox" name="is_available" style="width:auto;" {{ $item->is_available ? 'checked' : '' }}>
                        {{ __('messages.available') }}
                    </label>

                </form>
                <div class="actions" style="margin-top:10px;">
                    <button class="btn" type="submit" form="edit-item-{{ $item->id }}" data-menu-item-save>
                        {{ __('messages.update') }}
                    </button>

                <form method="POST"
                      action="{{ route('owner.menu_items.destroy', $item) }}"
                      onsubmit="return confirm('{{ __('messages.delete_item_confirm') }}')">
                    @csrf
                    @method('DELETE')

                    <button class="btn btn-danger" type="submit">
                        {{ __('messages.delete') }}
                    </button>
                </form>
                    <span id="edit-item-status-{{ $item->id }}" role="status"></span>
                </div>
                @endif

            </div>

        @empty
            <p class="page-subtitle">{{ __('messages.no_menu_items_yet') }}</p>
        @endforelse

    </div>

</div>

@if($isOwner && ($catalog || $managePosProducts))
<script>
    (() => {
        const label = document.getElementById('pos-connection');
        const saves = document.querySelectorAll('[data-pos-price-save]');
        const creationSave = document.querySelector('[data-pos-creation-save]');
        const creationStatuses = document.querySelectorAll('[data-pos-creation-status]');
        const endpoint = @json(route('owner.pos_prices.status'));
        const onlineText = @json(__('pos_prices.connection_online'));
        const offlineText = @json(__('pos_prices.connection_offline'));

        async function refreshPosConnection() {
            let online = false;
            let creationOnline = false;
            try {
                const response = await fetch(endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (response.ok) {
                    const state = await response.json();
                    online = state.online === true;
                    creationOnline = state.creation_online === true;
                    creationStatuses.forEach(element => {
                        const status = state.creation_statuses?.[element.dataset.posCreationStatus];
                        if (typeof status === 'string' && status !== element.textContent) element.textContent = status;
                    });
                }
            } catch {
                // The server still validates the connection when the form is submitted.
            }
            const connectionText = online || creationOnline ? onlineText : offlineText;
            if (label.textContent.trim() !== connectionText) label.textContent = connectionText;
            if (creationSave) creationSave.disabled = !creationOnline;
            saves.forEach(button => { button.disabled = !online; });
        }

        window.setInterval(refreshPosConnection, 10000);
    })();
</script>
@endif

<script>
    // Keep the upload within PHP's 2 MiB limit before it reaches Laravel.
    const imageUploadLimit = 2 * 1024 * 1024;
    const imageUploadError = @json(__('messages.item_image_prepare_failed'));

    async function prepareMenuItemImage(file) {
        if (!file || file.size <= imageUploadLimit) return file;

        const bitmap = await createImageBitmap(file);
        const canvas = document.createElement('canvas');
        try {
            const scale = Math.min(1, 900 / Math.max(bitmap.width, bitmap.height));
            canvas.width = Math.max(1, Math.round(bitmap.width * scale));
            canvas.height = Math.max(1, Math.round(bitmap.height * scale));
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.8));
            if (!blob || blob.type !== 'image/webp' || blob.size > imageUploadLimit) {
                throw new Error(imageUploadError);
            }
            const name = file.name.replace(/\.[^.]+$/, '');
            return new File([blob], name + '.webp', { type: blob.type });
        } finally {
            bitmap.close();
        }
    }

    const createForm = document.querySelector('[data-menu-item-create]');
    if (createForm) {
        const image = createForm.elements.namedItem('image');
        const button = createForm.querySelector('button[type="submit"]');
        const status = createForm.querySelector('[data-image-upload-status]');

        createForm.addEventListener('submit', async event => {
            if (button.disabled) {
                event.preventDefault();
                return;
            }
            const file = image.files[0];
            if (!file || file.size <= imageUploadLimit) return;

            event.preventDefault();
            button.disabled = true;
            status.textContent = '';
            try {
                const prepared = await prepareMenuItemImage(file);
                if (image.files[0] !== file) return;
                const transfer = new DataTransfer();
                transfer.items.add(prepared);
                image.files = transfer.files;
            } catch {
                status.textContent = imageUploadError;
                return;
            } finally {
                button.disabled = false;
            }
            createForm.requestSubmit(button);
        });
    }

    document.querySelectorAll('[data-menu-item-edit]').forEach(form => {
        const button = document.querySelector(`[data-menu-item-save][form="${form.id}"]`);
        const status = document.getElementById(form.id.replace('edit-item-', 'edit-item-status-'));
        const preview = form.querySelector('[data-menu-item-preview]');
        const image = form.elements.namedItem('image');
        const failure = @json(__('messages.item_save_failed'));

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (button.disabled) return;

            const data = new FormData(form);
            const submittedImage = image.files[0];
            button.disabled = true;
            status.textContent = '';
            try {
                const prepared = await prepareMenuItemImage(submittedImage);
                if (prepared !== submittedImage) data.set('image', prepared);
            } catch {
                status.textContent = imageUploadError;
                button.disabled = false;
                return;
            }
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: data,
                });
                const result = await response.json();
                if (!response.ok) {
                    status.textContent = response.status === 422 ? (result.message || failure) : failure;
                    return;
                }

                if (result.image_url) {
                    const thumbnail = preview.querySelector('img');
                    thumbnail.src = result.image_url;
                    thumbnail.alt = data.get('name');
                    preview.hidden = false;
                    if (image.files[0] === submittedImage) image.value = '';
                }
                status.textContent = result.message || failure;
            } catch {
                status.textContent = failure;
            } finally {
                button.disabled = false;
            }
        });
    });
</script>

</x-layouts.app>