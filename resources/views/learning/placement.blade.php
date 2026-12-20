@extends('portal')
@section('title',__('learning.placement'))
@section('content')
<div class="page-heading"><div><h1>{{ __('learning.placement') }}</h1><p>{{ __('learning.internal_test') }} {{ __('learning.answer_all') }}</p></div></div>
@if(!$attempt)<div class="panel form-panel"><p>{{ __('learning.test_not_ready') }}</p><a href="{{ url('account/learning') }}">{{ __('learning.path') }}</a></div>@else
<form action="{{ url('account/placement') }}" method="post">@csrf<input type="hidden" name="attempt_id" value="{{ $attempt->id }}">
@foreach(json_decode($attempt->questions_snapshot) as $question)@php($t=json_decode($question->translations,true))@php($localized=$t[app()->getLocale()]??$t['fr'])<fieldset class="panel form-panel placement-question"><legend>{{ $loop->iteration }} · {{ $localized['title'] }}</legend><p>{{ $question->points }} {{ __('learning.points') }}</p>@foreach(['A','B','C','D'] as $key)<label class="placement-option"><input type="radio" name="answers[{{ $question->id }}]" value="{{ $key }}" required @checked(old('answers.'.$question->id)===$key)><span>{{ $localized[$key] }}</span></label>@endforeach</fieldset>@endforeach
<button class="button">{{ __('learning.submit_test') }}</button></form>@endif
@endsection