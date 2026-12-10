@php
    $routeName = request()->route()?->getName();
    $pageKey = \App\Support\PublicSeoPages::TITLES[$routeName] ?? null;
    $siteName = 'AENHANCE';
    $locale = app()->getLocale();
    $title = $siteName;

    if ($pageKey !== null) {
        if ($pageKey !== 'home') {
            $titleLocale = in_array($locale, ['en', 'fr', 'ar'], true) ? $locale : 'en';
            $messages = json_decode(file_get_contents(resource_path("js/i18n/{$titleLocale}.json")), true, flags: JSON_THROW_ON_ERROR);
            $title = $messages['pageTitles'][$pageKey] . ' | ' . $siteName;
        }

        $description = __('seo.' . $pageKey);
        $canonicalParameters = [];
        if (in_array($routeName, ['blogs.index', 'ressources.index'], true)) {
            $pageNumber = filter_var(request()->query('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
            if ($pageNumber !== false) {
                $canonicalParameters['page'] = $pageNumber;
            }
        }
        $canonical = route($routeName, $canonicalParameters);
        $image = config('seo.image');
        $imageUrl = $image ? asset($image) : null;
    }
@endphp
<title inertia>{{ $title }}</title>
@if($pageKey !== null)
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta name="twitter:card" content="summary">
    @if($imageUrl)
        <meta property="og:image" content="{{ $imageUrl }}">
        <meta property="og:image:alt" content="{{ $siteName }}">
        <meta name="twitter:image" content="{{ $imageUrl }}">
        <meta name="twitter:image:alt" content="{{ $siteName }}">
    @endif
    @if(config('seo.twitter.site'))
        <meta name="twitter:site" content="{{ config('seo.twitter.site') }}">
    @endif
@else
    <meta name="robots" content="noindex">
@endif
