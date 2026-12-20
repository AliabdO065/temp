@extends('layout')
@section('title',$policy->title())
@push('head')@unless($policy->approved)<meta name="robots" content="noindex,nofollow">@endunless @endpush
@section('content')<section class="page-intro container"><span class="eyebrow">TCF ACADEMY BY SARA</span><h1>{{ $policy->title() }}</h1></section><section class="section container narrow section-tight prose">@unless($policy->approved)<div class="flash warning">{{ __('academy.legal_draft') }}</div>@endunless<p>{{ $policy->localized()['body']??'' }}</p><p>{{ __('academy.privacy_notice') }}</p></section>@endsection
