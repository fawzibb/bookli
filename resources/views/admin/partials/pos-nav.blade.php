<a class="nav-link {{ request()->routeIs('admin.pos.*') ? 'active' : '' }}" href="{{ route('admin.pos.index') }}" @if(request()->routeIs('admin.pos.*')) aria-current="page" @endif>POS subscriptions</a>
<a class="nav-link{{ request()->routeIs('admin.pdf-previews.*') ? ' active' : '' }}" href="{{ route('admin.pdf-previews.index') }}">PDF Previews</a>
