@extends('layout')
@section('title',__('academy.pricing'))
@section('content')
<section class="page-intro container"><span class="eyebrow">{{ __('academy.pricing') }}</span><h1>{{ __('academy.pricing_title') }}</h1><p>{{ __('academy.pricing_body') }}</p></section><section class="section container section-tight">@include('components.packages')<p class="source-note">{{ __('academy.fees_note') }}</p></section>
<div class="container section"><a class="button" href="{{ url('subscriptions') }}">{{ __('learning.plans') }}</a></div>@endsection
