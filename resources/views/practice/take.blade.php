@extends('portal')
@section('title',$learning->translated($test))
@section('content')
@php($graded=in_array($test->skill,\App\Services\Practice::GRADED,true))
<form class="practice-form" method="post" action="{{ url('account/practice/attempts/'.$attempt->id) }}" enctype="multipart/form-data" data-practice="{{ $attempt->id }}" data-deadline="{{ \Carbon\Carbon::parse($attempt->deadline_at,'UTC')->getTimestampMs() }}" data-confirm-text="{{ __('learning.confirm_submit') }}">@csrf
<div class="practice-bar" role="status"><strong>{{ $learning->translated($test) }}</strong><span class="practice-progress" aria-hidden="true"><i data-progress></i></span><span data-progress-label></span><span class="practice-timer" data-timer aria-label="{{ __('learning.time_left') }}">--:--</span></div>
<p class="practice-time-up" data-time-up hidden>{{ __('learning.time_up') }}</p>
<section class="panel form-panel practice-brief"><span class="eyebrow">{{ __('learning.skill_'.$test->skill) }} · {{ $test->duration_minutes }} {{ __('learning.minutes') }}</span>@php($body=$learning->translated($test,'body'))@if($body)<div class="practice-text" dir="auto">{!! nl2br(e($body)) !!}</div>@endif
@if($test->skill==='listening'&&$test->audio_path)<audio class="practice-audio" controls preload="metadata" controlsList="nodownload" src="{{ url('account/practice/'.$test->id.'/audio') }}"></audio>@endif</section>
@if($graded)@foreach($questions as $q)@php($t=json_decode($q['translations'],true))@php($l=$t[app()->getLocale()]??$t['fr'])
<fieldset class="panel form-panel placement-question" data-question><legend><span class="q-num">{{ $loop->iteration }}</span><bdi dir="auto">{{ $l['title'] }}</bdi></legend><div class="q-options">@foreach(['A','B','C','D'] as $key)<label class="placement-option"><input type="radio" name="answers[{{ $q['id'] }}]" value="{{ $key }}"><b class="q-key">{{ $key }}</b><span dir="auto">{{ $l[$key] }}</span></label>@endforeach</div></fieldset>@endforeach
@elseif($test->skill==='writing')
<section class="panel form-panel"><label>{{ __('learning.your_answer') }}<textarea name="text_answer" rows="14" maxlength="20000" dir="auto" data-writing></textarea></label><p class="form-help"><span data-words>0</span> {{ __('learning.words') }}</p></section>
@else
<section class="panel form-panel practice-recorder" data-recorder><p class="form-help">{{ __('learning.record_help') }}</p><div class="recorder-actions"><button type="button" class="button" data-record-start>@include('components.icon',['name'=>'mic']) {{ __('learning.record_start') }}</button><button type="button" class="button button-outline" data-record-stop hidden>{{ __('learning.record_stop') }}</button><span class="recording-dot" data-record-live hidden></span></div><audio controls data-record-preview hidden></audio><label>{{ __('learning.upload_recording') }}<input type="file" name="recording" accept="audio/*" data-record-file></label><p class="form-help" data-record-unsupported hidden>{{ __('learning.record_unsupported') }}</p></section>
@endif
<div class="sticky-actions"><button class="button" data-submit>{{ __('learning.submit_practice') }}</button></div></form>
<script src="{{ asset('practice.js') }}?v=20261224" defer></script>
@endsection
