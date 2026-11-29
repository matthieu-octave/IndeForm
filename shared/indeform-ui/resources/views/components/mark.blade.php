@props(['module' => 'compte', 'size' => null])
@php($initials = \Mowd\IndeformUi\Suite::module($module)['initials'])
<span {{ $attributes->class(['brand-mark', 'brand-mark-'.$size => $size]) }} aria-hidden="true"><b>{{ $initials[0] }}</b><i @class(['is-long' => mb_strlen($initials[1]) > 1])>{{ $initials[1] }}</i></span>
