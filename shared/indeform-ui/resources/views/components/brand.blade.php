@props(['module' => 'compte', 'href' => null, 'solution' => null])
@php
    $m = \Mowd\IndeformUi\Suite::module($module);
    [$first, $second] = \Mowd\IndeformUi\Suite::splitName($m['name']);
    $solution ??= $module === 'compte' ? 'le portail des formateurs indépendants' : 'une solution Indé’Form';
@endphp
<a class="brand" href="{{ $href ?? $m['url'] }}" aria-label="{{ $m['name'] }}, {{ $solution }}">
    <x-indeform::mark :module="$module" />
    <span class="brand-copy">
        <span class="brand-product">{{ $first }}@if ($second !== null)<span>’</span>{{ $second }}@endif</span>
        <span class="brand-solution">{{ $solution }}</span>
    </span>
</a>
