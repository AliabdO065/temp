{{-- Animated two-layer wave divider; colour comes from CSS (.wave svg fill). --}}
@php($w='<svg viewBox="0 0 1200 90" preserveAspectRatio="none" focusable="false"><path d="M0 45Q150 0 300 45T600 45T900 45T1200 45V90H0Z"/></svg>')
<div class="wave {{ $class ?? '' }}" aria-hidden="true">{!! $w.$w !!}</div>
