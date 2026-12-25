@extends('portal')
@section('title',__('learning.practice'))
@section('content')
@php($graded=in_array($test->skill,\App\Services\Practice::GRADED,true))
<div class="page-heading"><div><span class="eyebrow">{{ __('learning.skill_'.$test->skill) }}</span><h1>{{ $learning->translated($test) }}</h1><p>{{ \Carbon\Carbon::parse($attempt->completed_at)->format('d/m/Y H:i') }} @if($practice->isLate($attempt))<span class="status pending">{{ __('learning.late') }}</span>@endif</p></div><div class="row-actions">@if($attempt->test_id)<form method="post" action="{{ url('account/practice/'.$attempt->test_id) }}">@csrf<button class="button">{{ __('learning.try_again') }}</button></form>@endif<a class="button button-outline" href="{{ url('account/practice') }}">{{ __('learning.practice') }}</a></div></div>
<p class="practice-disclaimer">{{ __('learning.practice_disclaimer') }}</p>
@if($graded)@php($answers=json_decode($attempt->answers,true)??[])
<section class="panel form-panel learning-result"><div><span>{{ __('learning.score') }}</span><h2>{{ $attempt->score }} / {{ $attempt->possible }}</h2><p>{{ collect($questions)->filter(fn($q)=>($answers[$q['id']]??null)===$q['correct_answer'])->count() }} / {{ count($questions) }} {{ __('learning.correct_answers') }}</p></div><strong>{{ $attempt->percentage }}%</strong></section>
<section class="panel form-panel">@foreach($questions as $q)@php($tr=json_decode($q['translations'],true))@php($t=$tr[app()->getLocale()]??$tr['fr'])@php($given=$answers[$q['id']]??null)<article class="result-answer"><h2>{{ $loop->iteration }} · {{ $t['title'] }}</h2><p class="{{ $given===$q['correct_answer']?'correct-answer':'wrong-answer' }}">{{ __('academy.answer') }}: {{ $given?$t[$given]:__('learning.unanswered') }}</p>@if($given!==$q['correct_answer'])<strong class="correct-answer">{{ __('learning.correct_answer') }}: {{ $t[$q['correct_answer']] }}</strong>@endif</article>@endforeach</section>
@else
<section class="panel form-panel"><h2>{{ $test->skill==='writing'?__('learning.your_answer'):__('learning.your_recording') }}</h2>@if($test->skill==='writing')<div class="practice-text" dir="auto">{!! nl2br(e($attempt->text_answer ?: '—')) !!}</div><p class="form-help">{{ \App\Services\Practice::words($attempt->text_answer) }} {{ __('learning.words') }}</p>@elseif($attempt->recording_path)<audio controls preload="metadata" src="{{ url('account/practice/attempts/'.$attempt->id.'/recording') }}"></audio>@else<p>—</p>@endif</section>
@php($model=$learning->translated($test,'answer'))@if($model)<section class="panel form-panel model-answer"><h2>{{ __('learning.model_answer') }}</h2><div class="practice-text" dir="auto">{!! nl2br(e($model)) !!}</div><p class="form-help">{{ __('learning.self_review_help') }}</p></section>@endif
@endif
@endsection
