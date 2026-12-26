<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

@php
    $isExplore = isset($placement) && $placement === \App\Enums\BannerPlacement::Explore;
    $mockupId = $isExplore ? 'form-explore' : 'form-home';
@endphp

<div style="padding: 8px; box-sizing: border-box; width: 100%;">
    @include('filament.components.banner-phone-mockup', [
        'mockupId' => $mockupId,
        'label' => $isExplore ? 'Khám phá' : 'Trang chủ',
        'isExplore' => $isExplore,
        'isActive' => true,
        'includesStreakSlide' => false,
        'banners' => collect([(object) [
            'title' => $title,
            'description' => $description,
            'image_url' => $imageUrl,
        ]]),
        'transitionSpeed' => 0,
        'resolveImageUrl' => fn ($path) => $path ?? '',
    ])
</div>
