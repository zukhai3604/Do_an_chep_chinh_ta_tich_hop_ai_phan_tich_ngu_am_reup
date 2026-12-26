<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

@php
    $activeTab = $this->activeTab ?? 'homepage';
    $isHomeActive = $activeTab !== 'explore';
@endphp

<div style="padding: 12px 8px; box-sizing: border-box; width: 100%; font-family: 'Inter', sans-serif;">
    <div style="text-align: center; margin-bottom: 16px;">
        <span style="font-size: 13px; font-weight: 600; color: #374151;">Xem trước vị trí banner trên app</span>
    </div>

    <div style="display: flex; flex-wrap: wrap; gap: 24px; justify-content: center; align-items: flex-start; width: 100%;">
        @include('filament.components.banner-phone-mockup', [
            'mockupId' => 'home',
            'label' => 'Trang chủ',
            'isExplore' => false,
            'isActive' => $isHomeActive,
            'includesStreakSlide' => true,
            'banners' => $this->getHomeBanners(),
            'transitionSpeed' => $this->getHomeTransitionSpeedSeconds(),
            'widget' => $this,
        ])

        @include('filament.components.banner-phone-mockup', [
            'mockupId' => 'explore',
            'label' => 'Khám phá',
            'isExplore' => true,
            'isActive' => ! $isHomeActive,
            'includesStreakSlide' => false,
            'banners' => $this->getExploreBanners(),
            'transitionSpeed' => $this->getExploreTransitionSpeedSeconds(),
            'widget' => $this,
        ])
    </div>
</div>
