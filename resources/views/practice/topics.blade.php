@extends('layout')
@section('title',__('learning.topics_'.$skill))
@section('description',__('learning.topics_intro_'.$skill))
@section('content')
@php($user=auth()->user())
<section class="page-intro container"><span class="eyebrow">TCF CANADA</span><h1>{{ __('learning.topics_'.$skill) }}</h1><p>{{ __('learning.topics_intro_'.$skill) }}</p>
<div class="row-actions topic-tabs">@foreach(['writing','speaking'] as $s)<a class="button {{ $s===$skill?'':'button-outline' }}" href="{{ $site->url('topics/'.$s) }}" @if($s===$skill) aria-current="page" @endif>@include('components.icon',['name'=>\App\Services\Practice::SKILLS[$s]]) {{ __('learning.skill_'.$s) }}</a>@endforeach</div></section>
<section class="section container section-tight">
<details class="panel form-panel topic-method" open><summary><h2>{{ __('learning.methodology') }}</h2></summary><p>{{ __('learning.method_'.$skill.'_intro') }}</p><ol class="topic-tasks">@foreach(__('learning.method_'.$skill) as $task)<li><strong>{{ $task[0] }}</strong><span>{{ $task[1] }}</span></li>@endforeach</ol><p class="form-help">{{ __('learning.method_source') }}</p></details>
@forelse($months as $month=>$items)
<section class="topic-month"><h2>{{ \Carbon\Carbon::parse($month.'-01')->locale(app()->getLocale())->translatedFormat('F Y') }}</h2><div class="topic-grid">@foreach($items as $topic)@php($open=$user&&$practice->canTake($user,$topic))
<article class="panel topic-card"><h3>{{ $learning->translated($topic) }}</h3>@php($body=$learning->translated($topic,'body'))@if($body)<div class="practice-text" dir="auto">{!! nl2br(e($body)) !!}</div>@endif
@php($model=$learning->translated($topic,'answer'))@if($model&&$open)<details class="topic-model"><summary>{{ __('learning.model_answer') }}</summary><div class="practice-text" dir="auto">{!! nl2br(e($model)) !!}</div></details>@elseif($model)<p class="form-help">@include('components.icon',['name'=>'shield']) {{ __('learning.model_answer_members') }}</p>@endif
<div class="row-actions">@if($open)<form method="post" action="{{ url('account/practice/'.$topic->id) }}">@csrf<button class="button button-small">{{ __('learning.practice_topic') }}</button></form>@elseif($user)<a class="button button-small button-outline" href="{{ $site->url('subscriptions') }}">{{ __('learning.plans') }}</a>@else<a class="button button-small" href="{{ $site->url('register') }}">{{ __('learning.practice_topic') }}</a>@endif<small>@include('components.icon',['name'=>'clock']) {{ $topic->duration_minutes }} {{ __('learning.minutes') }}</small></div></article>@endforeach</div></section>
@empty<div class="empty-state">@include('components.icon',['name'=>\App\Services\Practice::SKILLS[$skill]])<p>{{ __('learning.topics_empty') }}</p></div>
@endforelse
</section>
@endsection
