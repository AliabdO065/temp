@extends('layout')
@section('title',__('academy.about'))
@section('content')
<section class="page-intro container"><div class="breadcrumbs"><a href="{{ $site->url() }}">{{ __('academy.home') }}</a><span>/</span>{{ __('academy.about') }}</div><span class="eyebrow">TCF ACADEMY BY SARA</span><h1>{{ __('academy.method_title') }}</h1><p>{{ __('academy.method_body') }}</p></section><section class="section container">@include('components.instructor')</section><section class="section section-tinted"><div class="container"><div class="section-heading centered"><span class="eyebrow">{{ __('academy.personalized') }}</span><h2>{{ __('academy.why_title') }}</h2></div>@include('components.skills')</div></section>
@endsection
