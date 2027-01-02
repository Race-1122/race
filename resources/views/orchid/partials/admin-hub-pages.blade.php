@if (!empty($pages))
<div class="row mb-3">
    @foreach ($pages as $page)
        <div class="col-md-6 col-lg-4 mb-3">
            <div class="bg-white rounded shadow-sm p-4 h-100">
                <h6 class="mb-2">{{ $page['title'] }}</h6>
                <p class="small text-muted mb-3">{{ $page['desc'] }}</p>
                <a class="btn btn-outline-primary btn-sm" href="{{ route($page['route'], $page['params'] ?? []) }}">{{ __('Open') }}</a>
            </div>
        </div>
    @endforeach
</div>
@endif