<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Services\AcademyMail;
use App\Services\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicController
{
    public function index()
    {
        return view('home', ['courses' => Content::published()->where('kind', 'course')->orderBy('sort_order')->limit(3)->get(), 'packages' => Content::published()->where('kind', 'package')->orderBy('sort_order')->get(), 'faqs' => Content::published()->where('kind', 'faq')->orderBy('sort_order')->get(), 'articles' => Content::published()->where('kind', 'article')->latest('published_at')->limit(3)->get(), 'testimonials' => Content::published()->where('kind', 'testimonial')->get()]);
    }

    public function about()
    {
        return view('about');
    }

    public function preparation()
    {
        return view('preparation', ['courses' => Content::published()->where('kind', 'course')->orderBy('sort_order')->get()]);
    }

    public function catalog(Request $request)
    {
        return view('catalog', ['items' => Content::published()->where('kind', 'course')->orderBy('sort_order')->get()]);
    }

    public function course(string $slug)
    {
        $course = Content::published()->where(['kind' => 'course', 'slug' => $slug])->firstOrFail();

        return view('course', compact('course') + ['related' => Content::published()->where('kind', 'course')->where('id', '!=', $course->id)->limit(3)->get()]);
    }

    public function resources()
    {
        return view('resources', ['items' => Content::published()->where('kind', 'article')->latest('published_at')->get()]);
    }

    public function article(string $slug)
    {
        $article = Content::published()->where(['kind' => 'article', 'slug' => $slug])->firstOrFail();

        return view('article', compact('article'));
    }

    public function pricing()
    {
        return view('pricing', ['packages' => Content::published()->where('kind', 'package')->orderBy('sort_order')->get()]);
    }

    public function contact()
    {
        return view('contact');
    }

    public function sendContact(Request $r, AcademyMail $mail)
    {
        $data = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:200', 'phone' => 'nullable|string|max:30', 'subject' => 'required|string|max:160', 'message' => 'required|string|max:4000', 'consent' => 'accepted', 'website' => 'prohibited']);
        unset($data['website']);
        $data['consent'] = true;
        $data['locale'] = app()->getLocale();
        $data['created_at'] = now();
        $data['updated_at'] = now();
        DB::table('contact_messages')->insert($data);
        $mail->queue($data['email'], $data['locale'], __('academy.contact_subject'), __('academy.contact_mail'));

        return back()->with('success', __('academy.sent').(! config('academy.email_enabled') ? ' '.__('academy.mail_held') : ''));
    }

    public function policy(string $slug)
    {
        abort_unless(in_array($slug, ['privacy', 'terms', 'refund']), 404);

        return view('policy', ['policy' => Content::where(['kind' => 'policy', 'slug' => $slug])->firstOrFail()]);
    }

    public function review(Request $r, int $stage)
    {
        abort_unless($stage >= 1 && $stage <= 4 && $r->query('version') === app(Site::class)->get('review_version', '1'), 403);
        session(['review' => ['stage' => $stage, 'expires' => (int) $r->query('expires'), 'version' => $r->query('version')]]);

        return redirect('/');
    }

    public function sitemap()
    {
        $site = app(Site::class);
        $paths = ['', 'about', 'contact'];
        foreach (Content::published()->where('kind', 'policy')->get() as $policy) {
            $paths[] = 'policies/'.$policy->slug;
        }
        if ((int) $site->get('public_stage', '4') >= 2) {
            $paths = array_merge($paths, ['courses', 'tcf-preparation', 'resources', 'pricing', 'subscriptions']);
            foreach (Content::published()->whereIn('kind', ['course', 'article'])->get() as $c) {
                $paths[] = ($c->kind === 'course' ? 'courses/' : 'resources/').$c->slug;
            }
        }

        if ((int) $site->get('public_stage', '4') >= 3) {
            $paths = array_merge($paths, ['topics/writing', 'topics/speaking']);
        }

        return response()->view('sitemap', compact('paths'))->header('Content-Type', 'application/xml');
    }
}
