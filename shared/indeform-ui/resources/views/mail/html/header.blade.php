@props(['url'])
@php
    // En-tête des e-mails : même monogramme que l’en-tête des applications (image PNG, les SVG et le CSS
    // positionné étant mal rendus par les messageries). Le module est déduit du nom de l’application.
    $slotText = str_replace(['’', "'"], '', html_entity_decode(trim(strip_tags((string) $slot)), ENT_QUOTES | ENT_HTML5));
    $code = 'compte';
    foreach (\Mowd\IndeformUi\Suite::modules() as $candidate => $m) {
        if ($candidate !== 'compte' && str_contains($slotText, str_replace(['’', "'"], '', $m['name']))) {
            $code = $candidate;
            break;
        }
    }
    $module = \Mowd\IndeformUi\Suite::module($code);
    [$first, $second] = \Mowd\IndeformUi\Suite::splitName($module['name']);
    $logo = asset('vendor/indeform/mail/mark-'.$code.'.png');
@endphp
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; color: #1f2a22; text-decoration: none;">
<img src="{{ $logo }}" width="42" height="42" alt="" style="display: inline-block; width: 42px; height: 42px; border: 0; vertical-align: middle;">
<span style="display: inline-block; margin-left: 10px; vertical-align: middle; font-size: 21px; font-weight: 800; letter-spacing: -0.04em; color: #1f2a22;">{{ $first }}@if ($second !== null)<span style="color: #f19224;">’</span>{{ $second }}@endif</span>
</a>
</td>
</tr>
