@php($admin=auth()->user()->isAdmin())
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale()==='ar'?'rtl':'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>@yield('title',__('academy.dashboard')) · {{ $site->get('site_name') }}</title><link rel="icon" href="{{ asset($site->get('logo_image') ?: 'logo.svg') }}">
@foreach(['manrope.css','tajawal.css','academy.css','portal.css','studio.css','learning.css','canada.css'] as $css)<link rel="stylesheet" href="{{ asset($css) }}?v=20261226">@endforeach
<script src="{{ asset('academy.js') }}" defer></script></head>
<body class="portal-body"><aside class="sidebar"><a class="brand" href="{{ url($admin?'admin':'account') }}"><img src="{{ asset($site->get('logo_image') ?: 'logo.svg') }}" width="38" height="38" alt=""><span><strong>{{ $site->get('site_name','TCF Academy by Sara') }}</strong></span></a><span class="sidebar-label">{{ __($admin?'academy.admin':'academy.account') }}</span>
<nav>
@if($admin)
@php($groups=[
 'academy.dashboard'=>['admin'=>['dashboard','grid'],'admin/students'=>['students','users']],
 'academy.learning_path'=>['admin/learning/levels'=>['learning_levels','layers'],'admin/learning/lessons'=>['learning_lessons','book'],'admin/learning/questions'=>['learning_questions','file'],'admin/learning/practice'=>['practice_tests','clock'],'admin/learning/practice-questions'=>['practice_questions','file']],
 'academy.payments'=>['admin/learning/plans'=>['learning_plans','credit'],'admin/learning/methods'=>['learning_methods','settings'],'admin/transfers'=>['learning_transfers','credit'],'admin/payments'=>['payments','credit']],
 'academy.content'=>['admin/content/course'=>['courses','book'],'admin/content/package'=>['packages','layers'],'admin/content/article'=>['articles','file'],'admin/content/faq'=>['faqs','chat'],'admin/content/testimonial'=>['testimonials','users'],'admin/content/policy'=>['policies','file']],
 'academy.settings'=>['admin/bookings'=>['bookings','calendar'],'admin/availability'=>['availability','clock'],'admin/messages'=>['messages','chat'],'admin/mail'=>['mail','file'],'admin/stages'=>['stages','layers'],'admin/features'=>['learning_features','layers'],'admin/settings'=>['settings','settings']]
])
@foreach($groups as $heading=>$links)
@php($links=array_filter($links,fn($value,$path)=>$site->adminVisible($path),ARRAY_FILTER_USE_BOTH))
@continue(empty($links))
@php($expanded=collect(array_keys($links))->contains(fn($p)=>request()->path()===$p || ($p!=='admin' && str_starts_with(request()->path(),$p.'/'))))
<details class="sidebar-group" @if($expanded) open @endif><summary>{{ __($heading) }}<span aria-hidden="true">⌄</span></summary><div class="sidebar-group-links">
@foreach($links as $path=>[$label,$icon])<a href="{{ url($path) }}" @class(['active'=>request()->path()===$path])>@include('components.icon',['name'=>$icon])<span>{{ __('academy.'.$label) }}</span></a>@endforeach
</div></details>
@endforeach
@else
@php($links=['account'=>['dashboard','grid'],'account/learning'=>['learning_path','layers'],'account/practice'=>['practice','clock'],'account/placement'=>['learning_placement','file'],'account/subscriptions'=>['learning_subscriptions','credit'],'account/courses'=>['my_courses','book'],'account/bookings'=>['my_bookings','calendar'],'account/payments'=>['my_payments','credit'],'account/profile'=>['profile','user']])
@foreach($links as $path=>[$label,$icon])<a href="{{ url($path) }}" @class(['active'=>request()->path()===$path])>@include('components.icon',['name'=>$icon])<span>{{ __('academy.'.$label) }}</span></a>@endforeach
@endif
</nav><div class="sidebar-foot"><a href="{{ url('/') }}" target="_blank" rel="noopener">@include('components.icon',['name'=>'globe']) {{ __('academy.view_site') }}</a><form method="post" action="{{ url('logout') }}">@csrf<button>{{ __('academy.logout') }}</button></form></div></aside>
<div class="portal-main"><header class="portal-header"><button class="sidebar-toggle" aria-expanded="false" aria-label="{{ __('academy.quick_links') }}">☰</button><div class="portal-breadcrumb">TCF Academy <span>/</span> {{ __($admin?'academy.admin':'academy.account') }}</div><div class="portal-header-actions"><div class="portal-languages">@foreach($admin?['ar','en']:array_keys($site->locales()) as $locale)<form class="language-form" method="post" action="{{ $admin?url('admin/language/'.$locale):$site->translateUrl($locale) }}">@csrf<input type="hidden" name="return" value="{{ request()->getRequestUri() }}"><button type="submit" lang="{{ $locale }}" @if(app()->getLocale()===$locale) aria-current="true" @endif>{{ strtoupper($locale) }}</button></form>@endforeach</div><span class="portal-avatar">{{ mb_substr(auth()->user()->name,0,1) }}</span><span>{{ auth()->user()->name }}</span></div></header>
<main class="portal-content">@unless(app()->environment('production'))<div class="environment-note">{{ __('academy.development') }}</div>@endunless
@if(session('success'))<div class="flash success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="flash error" role="alert"><strong>{{ __('academy.form_error') }}</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(!$admin&&!auth()->user()->hasVerifiedEmail())<div class="flash warning"><a href="{{ url('account/verify') }}">{{ __('academy.verify_title') }}</a></div>@endif
@yield('content')</main><footer class="portal-footer"><span>{{ $site->get('site_name') }}</span><span>{{ __('academy.independent') }}</span></footer></div>
<dialog class="confirm-dialog"><h2>{{ __('academy.confirm_delete') }}</h2><div><button class="button button-danger" data-confirm-yes>{{ __('academy.delete') }}</button><button class="button button-outline" data-close>{{ __('academy.cancel') }}</button></div></dialog><div class="toast" role="status"></div></body></html>
