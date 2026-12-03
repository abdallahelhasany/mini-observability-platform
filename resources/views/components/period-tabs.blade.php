@props(['period', 'extra' => []])
<div class="tabs" role="tablist" aria-label="Period">
    @foreach (\App\Enums\Period::cases() as $p)
        <a href="{{ url()->current() }}?{{ http_build_query($extra + ['period' => $p->value]) }}" class="{{ $p === $period ? 'active' : '' }}">{{ $p->value }}</a>
    @endforeach
</div>
