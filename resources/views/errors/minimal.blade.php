@php
 $locale=app()->getLocale();
 $messages=['fr'=>['Cette page est indisponible.','Revenir à l’accueil'],'ar'=>['الصفحة غير متاحة حاليًا.','العودة للرئيسية'],'en'=>['This page is currently unavailable.','Back to home']][$locale];
@endphp
<!doctype html><html lang="{{ $locale }}" dir="{{ $locale==='ar'?'rtl':'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>@yield('code') · TCF Academy by Sara</title><link rel="stylesheet" href="/manrope.css"><link rel="stylesheet" href="/tajawal.css"><link rel="stylesheet" href="/academy.css"></head><body><main class="container" style="min-height:85vh;display:grid;place-content:center;text-align:center"><img src="/logo.svg" width="52" height="52" alt="TCF Academy" style="margin:auto"><h1>@yield('code')</h1><p>{{ $messages[0] }}</p><a class="button" href="/">{{ $messages[1] }}</a></main></body></html>
