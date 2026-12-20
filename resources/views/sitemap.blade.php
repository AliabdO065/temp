{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">@foreach($paths as $path)<url><loc>{{ rtrim($site->get('primary_domain')?:config('app.url'),'/').($path?'/'.$path:'/') }}</loc></url>@endforeach</urlset>
