@php
    $seoTitle = $title ?? null;
    $seoDesc = $description ?? null;
    // Every page gets one absolute share image; WhatsApp and Facebook ignore relative ones.
    $seoImage = $shareImage ?? \App\Services\Content\ShareImage::for(null);
    $seoType = $type ?? null;

    if ($seoTitle) {
        \Artesaos\SEOTools\Facades\SEOMeta::setTitle($seoTitle, false);
        \Artesaos\SEOTools\Facades\OpenGraph::setTitle($seoTitle);
        \Artesaos\SEOTools\Facades\TwitterCard::setTitle($seoTitle);
        \Artesaos\SEOTools\Facades\JsonLd::setTitle($seoTitle);
    }
    if ($seoDesc) {
        \Artesaos\SEOTools\Facades\SEOMeta::setDescription($seoDesc);
        \Artesaos\SEOTools\Facades\OpenGraph::setDescription($seoDesc);
        \Artesaos\SEOTools\Facades\TwitterCard::setDescription($seoDesc);
        \Artesaos\SEOTools\Facades\JsonLd::setDescription($seoDesc);
    }
    \Artesaos\SEOTools\Facades\OpenGraph::addImage($seoImage['url'], \Illuminate\Support\Arr::only($seoImage, ['width', 'height']));
    \Artesaos\SEOTools\Facades\TwitterCard::setImage($seoImage['url']);
    \Artesaos\SEOTools\Facades\JsonLdMulti::setImages([$seoImage['url']]);
    if ($seoType) {
        \Artesaos\SEOTools\Facades\OpenGraph::addProperty('type', $seoType);
    }
@endphp

{!! SEO::generate() !!}
<meta property="twitter:title" content="{{ $seoTitle ?? 'WALHI Jawa Barat' }}">
<meta property="twitter:description" content="{{ $seoDesc ?? 'Organisasi gerakan lingkungan hidup independen terbesar di Jawa Barat.' }}">
<meta property="twitter:image" content="{{ $seoImage['url'] }}">
<link rel="canonical" href="{{ url()->current() }}">
<meta name="google-site-verification" content="google8abf3dd50328ee1e">
