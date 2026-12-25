{{-- WhatsApp QR card: shown only when a WhatsApp number is configured. --}}
@php($qr=$site->whatsappQr())
@if($qr)<a class="qr-card {{ $class ?? '' }}" href="{{ $site->whatsapp() }}" target="_blank" rel="noopener"><span class="qr-code">{!! $qr !!}</span><span class="qr-text"><strong>{{ __('academy.whatsapp') }}</strong><small>{{ __('academy.scan_whatsapp') }}</small><small dir="ltr">{{ $site->get('whatsapp') }}</small></span></a>@endif
