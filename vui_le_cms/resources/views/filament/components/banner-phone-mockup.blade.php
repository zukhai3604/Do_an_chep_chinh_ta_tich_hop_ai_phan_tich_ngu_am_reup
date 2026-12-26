@php
    /** @var string $mockupId */
    /** @var \Illuminate\Support\Collection<int, \App\Models\Banner> $banners */
    /** @var bool $isExplore */
    $mockupId = $mockupId ?? 'banner';
    $banners = $banners ?? collect();
    $includesStreakSlide = $includesStreakSlide ?? false;
    $transitionSpeed = (int) ($transitionSpeed ?? 3);
    $isExplore = $isExplore ?? false;
    $label = $label ?? ($isExplore ? 'Khám phá' : 'Trang chủ');
    $isActive = $isActive ?? false;
    $navActive = '#4B2E2B';
    $navInactive = '#9ca3af';
    $bannerHeight = $isExplore ? 140 : 120;
    $bannerRadius = $isExplore ? 20 : 24;
    $totalSlides = ($includesStreakSlide ? 1 : 0) + count($banners);
    $widget = $widget ?? null;
@endphp

<script>
    (function() {
        const prefix = @json($mockupId);
        let currentSlideIndex = 0;
        const totalSlidesCount = {{ $totalSlides }};
        const slideIntervalSpeed = {{ $transitionSpeed * 1000 }};
        let autoSlideInterval;

        function slideId(index) {
            return prefix + '-slide-' + index;
        }

        function dotId(index) {
            return prefix + '-dot-' + index;
        }

        function selectBannerSlide(index) {
            currentSlideIndex = index;
            for (let i = 0; i < totalSlidesCount; i++) {
                const slide = document.getElementById(slideId(i));
                const dot = document.getElementById(dotId(i));
                if (slide) {
                    slide.style.display = (i === index) ? 'flex' : 'none';
                }
                if (dot) {
                    dot.style.backgroundColor = (i === index) ? '#4C3024' : 'rgba(76, 48, 36, 0.3)';
                }
            }
        }

        window[prefix + 'SelectBanner'] = function(index) {
            selectBannerSlide(index);
            startAutoSlide();
        };

        function startAutoSlide() {
            if (autoSlideInterval) {
                clearInterval(autoSlideInterval);
            }
            if (slideIntervalSpeed > 0 && totalSlidesCount > 1) {
                autoSlideInterval = setInterval(() => {
                    currentSlideIndex = (currentSlideIndex + 1) % totalSlidesCount;
                    selectBannerSlide(currentSlideIndex);
                }, slideIntervalSpeed);
            }
        }

        setTimeout(() => {
            selectBannerSlide(0);
            startAutoSlide();
        }, 100);
    })();
</script>

<div style="flex: 1 1 0%; min-width: 0; display: flex; flex-direction: column; align-items: center; box-sizing: border-box;">
    <div style="width: 100%; text-align: center; margin-bottom: 10px;">
        <span style="display: inline-block; font-weight: 700; font-size: 13px; color: {{ $isActive ? '#991B1B' : '#374151' }}; padding: 4px 12px; border-radius: 9999px; background: {{ $isActive ? '#FEE2E2' : '#F3F4F6' }}; border: 1px solid {{ $isActive ? '#FECACA' : '#E5E7EB' }};">
            {{ $label }}
        </span>
        <div style="font-size: 11px; color: #6B7280; margin-top: 4px;">
            {{ $isExplore ? 'Cao 140px · tỉ lệ 2.4:1' : 'Cao 120px · tỉ lệ 2.8:1' }}
        </div>
    </div>

    <div style="position: relative; margin: 0 auto; background-color: #1f2937; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); overflow: hidden; border: 10px solid {{ $isActive ? '#991B1B' : '#1f2937' }}; border-radius: 2.25rem; height: 560px; width: 100%; max-width: 280px; min-width: 220px; font-family: 'Inter', sans-serif; box-sizing: border-box;">
        <div style="height: 100%; width: 100%; color: #2e1f1b; display: flex; flex-direction: column; justify-content: space-between; user-select: none; overflow: hidden; background-color: #F5EFE6; padding-top: 14px; box-sizing: border-box;">
            <div style="flex: 1 1 0%; overflow-y: auto; padding-bottom: 8px; box-sizing: border-box;">
                @if(!$isExplore)
                <div style="background-color: #ffffff; margin: 6px 12px 0 12px; padding: 12px; display: flex; align-items: center; justify-content: space-between; border-radius: 20px; border: 1px solid #E8DCCD; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); box-sizing: border-box;">
                    <div style="display: flex; align-items: center;">
                        <div style="width: 36px; height: 36px; border-radius: 9999px; display: flex; align-items: center; justify-content: center; overflow: hidden; background-color: #C2A27C; flex-shrink: 0;">
                            <svg style="width: 28px; height: 28px; color: #ffffff; margin-bottom: -3px;" viewBox="0 0 24 24" fill="currentColor">
                                <path fill-rule="evenodd" d="M7.5 6a4.5 4.5 0 119 0 4.5 4.5 0 01-9 0zM3.751 20.105a8.25 8.25 0 0116.498 0 .75.75 0 01-.437.695A18.683 18.683 0 0112 22.5c-2.786 0-5.433-.608-7.812-1.7a.75.75 0 01-.437-.695z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <div style="margin-left: 10px; display: flex; flex-direction: column;">
                            <span style="display: block; font-weight: 500; font-size: 10px; color: #5E5452; margin: 0; padding: 0; line-height: 1.2;">Chào mừng quay trở lại,</span>
                            <h4 style="font-weight: 800; font-size: 13px; margin: 2px 0 0 0; color: #2E1F1B; padding: 0; line-height: 1.2;">
                                {{ auth()->user()?->name ?? 'Người dùng' }}
                            </h4>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 4px; padding-right: 2px; flex-shrink: 0;">
                        <svg style="width: 20px; height: 20px;" viewBox="0 0 24 24" fill="#FF9800">
                            <path d="M13.5 1.515s.74 2.65.74 4.8c0 2.06-1.35 3.73-3.41 3.73-2.07 0-3.63-1.67-3.63-3.73l.03-.36C5.21 7.355 4 9.675 4 12.295c0 4.39 3.58 7.96 8 7.96s8-3.57 8-7.96c0-4.73-4.13-9.52-6.5-10.78zM12.1 17.34c-2.28 0-4.14-1.85-4.14-4.14 0-2.31 1.9-4.35 4.35-4.51.15 1.83.67 3.32 1.97 4.62 1.3 1.3 2.92 1.83 4.14 1.83-1.12 1.38-2.6 2.2-6.32 2.2z" />
                        </svg>
                        <span style="font-weight: 800; font-size: 13px; color: #2E1F1B;">1</span>
                    </div>
                </div>
                @else
                <div style="margin: 12px 12px 0 12px; padding: 0 4px;">
                    <span style="font-weight: 800; font-size: 13px; color: #2E1F1B;">Khám phá</span>
                </div>
                @endif

                <div style="position: relative; margin: {{ $isExplore ? '10px' : '16px' }} 12px 0 12px; box-sizing: border-box;">
                    @if($includesStreakSlide)
                    <div id="{{ $mockupId }}-slide-0" style="position: relative; overflow: hidden; background-color: #4C3024; height: {{ $bannerHeight }}px; border-radius: {{ $bannerRadius }}px; box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08); padding: 20px; display: flex; align-items: center; box-sizing: border-box; width: 100%;">
                        <div style="margin-right: 12px; flex-shrink: 0; display: flex; align-items: center; justify-content: center;">
                            <svg style="width: 40px; height: 40px;" viewBox="0 0 24 24" fill="#FF9800">
                                <path d="M13.5 1.515s.74 2.65.74 4.8c0 2.06-1.35 3.73-3.41 3.73-2.07 0-3.63-1.67-3.63-3.73l.03-.36C5.21 7.355 4 9.675 4 12.295c0 4.39 3.58 7.96 8 7.96s8-3.57 8-7.96c0-4.73-4.13-9.52-6.5-10.78zM12.1 17.34c-2.28 0-4.14-1.85-4.14-4.14 0-2.31 1.9-4.35 4.35-4.51.15 1.83.67 3.32 1.97 4.62 1.3 1.3 2.92 1.83 4.14 1.83-1.12 1.38-2.6 2.2-6.32 2.2z" />
                            </svg>
                        </div>
                        <div style="flex: 1 1 0%; min-width: 0; color: #ffffff; display: flex; flex-direction: column; justify-content: center;">
                            <h5 style="font-weight: 800; color: #ffffff; font-size: 15px; margin: 0; padding: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; line-height: 1.3;">
                                Chuỗi 1 ngày học tập!
                            </h5>
                            <p style="color: #ffffff; margin-top: 4px; line-height: 1.4; font-size: 11.5px; opacity: 0.85; margin: 4px 0 0 0; padding: 0; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                Đừng bỏ lỡ bài học hôm nay nhé.
                            </p>
                        </div>
                    </div>
                    @endif

                    @forelse($banners as $index => $banner)
                        @php
                            $resolvedImageUrl = ($widget && method_exists($widget, 'getImageUrl'))
                                ? $widget->getImageUrl($banner->image_url)
                                : '';
                            $slideIndex = ($includesStreakSlide ? 1 : 0) + $index;
                        @endphp
                        <div id="{{ $mockupId }}-slide-{{ $slideIndex }}" style="position: relative; overflow: hidden; background-color: #4C3024; height: {{ $bannerHeight }}px; border-radius: {{ $bannerRadius }}px; box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08); box-sizing: border-box; width: 100%;{{ $slideIndex === 0 ? '' : ' display: none;' }}">
                            @if($resolvedImageUrl)
                                <img src="{{ $resolvedImageUrl }}" style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover;" alt="Banner" />
                                <div style="position: absolute; inset: 0; background: linear-gradient(90deg, rgba(0,0,0,0.75) 0%, rgba(0,0,0,0.15) 100%);"></div>
                            @endif
                            <div style="position: absolute; inset: 0; padding: 20px; display: flex; align-items: center; z-index: 10; box-sizing: border-box;">
                                @if(!$resolvedImageUrl)
                                    <div style="margin-right: 12px; flex-shrink: 0; display: flex; align-items: center; justify-content: center;">
                                        <svg style="width: 40px; height: 40px;" viewBox="0 0 24 24" fill="#FF9800">
                                            <path d="M13.5 1.515s.74 2.65.74 4.8c0 2.06-1.35 3.73-3.41 3.73-2.07 0-3.63-1.67-3.63-3.73l.03-.36C5.21 7.355 4 9.675 4 12.295c0 4.39 3.58 7.96 8 7.96s8-3.57 8-7.96c0-4.73-4.13-9.52-6.5-10.78zM12.1 17.34c-2.28 0-4.14-1.85-4.14-4.14 0-2.31 1.9-4.35 4.35-4.51.15 1.83.67 3.32 1.97 4.62 1.3 1.3 2.92 1.83 4.14 1.83-1.12 1.38-2.6 2.2-6.32 2.2z" />
                                        </svg>
                                    </div>
                                @endif
                                <div style="flex: 1 1 0%; min-width: 0; color: #ffffff; display: flex; flex-direction: column; justify-content: center;">
                                    <h5 style="font-weight: 800; color: #ffffff; font-size: 15px; margin: 0; padding: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; line-height: 1.3;">
                                        {{ $banner->title }}
                                    </h5>
                                    <p style="color: #ffffff; margin-top: 4px; line-height: 1.4; font-size: 11.5px; opacity: 0.85; margin: 4px 0 0 0; padding: 0; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                        {{ $banner->description }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    @empty
                        @if(!$includesStreakSlide)
                        <div style="position: relative; overflow: hidden; background-color: #4C3024; height: {{ $bannerHeight }}px; border-radius: {{ $bannerRadius }}px; box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08); box-sizing: border-box; width: 100%; display: flex; align-items: center; justify-content: center; padding: 16px;">
                            <span style="color: rgba(255,255,255,0.7); font-size: 11px; text-align: center;">Chưa có banner {{ $isExplore ? 'Khám phá' : 'Trang chủ' }}</span>
                        </div>
                        @endif
                    @endforelse

                    @if($totalSlides > 1)
                        <div style="display: flex; justify-content: center; align-items: center; margin-top: 10px; gap: 6px; width: 100%;">
                            @for($i = 0; $i < $totalSlides; $i++)
                                <button
                                    id="{{ $mockupId }}-dot-{{ $i }}"
                                    onclick="{{ $mockupId }}SelectBanner({{ $i }})"
                                    style="width: 8px; height: 8px; border-radius: 50%; border: none; cursor: pointer; transition: background-color 0.3s; background-color: {{ $i === 0 ? '#4C3024' : 'rgba(76, 48, 36, 0.3)' }}; padding: 0; outline: none; margin: 0;">
                                </button>
                            @endfor
                        </div>
                    @endif
                </div>
            </div>

            <div style="background-color: #ffffff; border-top: 1px solid #E5E2D9; display: flex; justify-content: space-around; align-items: center; height: 48px; padding-bottom: 1px; z-index: 20; box-sizing: border-box;">
                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; flex: 1 1 0%; cursor: default; color: {{ $isExplore ? $navInactive : $navActive }};">
                    <svg style="width: 20px; height: 20px;" fill="{{ $isExplore ? 'none' : 'currentColor' }}" stroke="{{ $isExplore ? 'currentColor' : 'none' }}" stroke-width="2.5" viewBox="0 0 20 20">
                        <path d="M10.707 2.293a1 1 0 00-1.414 0l-7 7a1 1 0 001.414 1.414L4 10.414V17a1 1 0 001 1h2a1 1 0 001-1v-2a1 1 0 011-1h2a1 1 0 011 1v2a1 1 0 001 1h2a1 1 0 001-1v-6.586l.293.293a1 1 0 001.414-1.414l-7-7z" />
                    </svg>
                    <span style="font-size: 8.5px; font-weight: {{ $isExplore ? 'normal' : 'bold' }}; margin-top: 1px; line-height: 1;">Trang chủ</span>
                </div>
                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; flex: 1 1 0%; cursor: default; color: {{ $navInactive }};">
                    <svg style="width: 20px; height: 20px;" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <span style="font-size: 8.5px; margin-top: 1px; line-height: 1;">Tìm kiếm</span>
                </div>
                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; flex: 1 1 0%; cursor: default; color: {{ $isExplore ? $navActive : $navInactive }};">
                    <svg style="width: 20px; height: 20px;" fill="{{ $isExplore ? 'currentColor' : 'none' }}" stroke="{{ $isExplore ? 'none' : 'currentColor' }}" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 22C17.5228 22 22 17.5228 22 12C22 6.47715 17.5228 2 12 2C6.47715 2 2 6.47715 2 12C2 17.5228 6.47715 22 12 22Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.2426 7.75736L13.4142 13.4142L7.75736 16.2426L10.5858 10.5858L16.2426 7.75736Z" />
                    </svg>
                    <span style="font-size: 8.5px; font-weight: {{ $isExplore ? 'bold' : 'normal' }}; margin-top: 1px; line-height: 1;">Khám phá</span>
                </div>
                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; flex: 1 1 0%; cursor: default; color: {{ $navInactive }};">
                    <svg style="width: 20px; height: 20px;" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                    </svg>
                    <span style="font-size: 8.5px; margin-top: 1px; line-height: 1;">Thư viện</span>
                </div>
            </div>

            <div style="width: 100%; background-color: #ffffff; display: flex; justify-content: center; align-items: flex-end; padding-bottom: 4px; height: 10px; box-sizing: border-box;">
                <div style="background-color: #d1d5db; border-radius: 9999px; width: 80px; height: 3px;"></div>
            </div>
        </div>
    </div>
</div>
