@extends('layout')
@section('title',__('academy.resources'))
@section('content')
<section class="page-intro container"><span class="eyebrow">{{ __('academy.resources') }}</span><h1>{{ __('academy.resources_title') }}</h1><p>{{ __('academy.resources_body') }}</p></section><section class="section container section-tight">@if($items->isEmpty())<div class="empty-state">@include('components.icon',['name'=>'book'])<p>{{ __('academy.resources_empty') }}</p><a class="button button-outline" href="{{ config('academy.source') }}" target="_blank" rel="noopener">{{ __('academy.official_info') }}</a></div>@else<form data-article-search class="resource-search"><label>{{ __('academy.search') }}<input type="search" name="q"></label></form><div class="article-grid">@foreach($items as $article)@include('components.article-card')@endforeach</div><p class="article-empty" hidden>{{ __('academy.no_results') }}</p>@endif</section>
@endsection
