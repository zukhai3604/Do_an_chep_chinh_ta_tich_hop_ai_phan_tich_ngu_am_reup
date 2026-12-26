<?php


return [

    'groups' => [
        'content' => 'Nội dung',
        'community' => 'Cộng đồng',
        'system' => 'Hệ thống',
    ],

    'modules' => [
        'audios' => [
            'label' => 'Bài nghe (Audio)',
            'group' => 'content',
            'permissions' => [
                'view' => ['label' => 'Xem danh sách & chi tiết'],
                'create' => ['label' => 'Tạo mới'],
                'update' => ['label' => 'Chỉnh sửa & upload file'],
                'delete' => ['label' => 'Xóa bài nghe'],
                'approve' => ['label' => 'Duyệt / từ chối bài user đăng'],
            ],
        ],
        'playlists' => [
            'label' => 'Playlist',
            'group' => 'content',
            'permissions' => [
                'view' => ['label' => 'Xem danh sách & chi tiết'],
                'create' => ['label' => 'Tạo mới'],
                'update' => ['label' => 'Chỉnh sửa'],
                'delete' => ['label' => 'Xóa'],
            ],
        ],
        'banners' => [
            'label' => 'Banner',
            'group' => 'content',
            'permissions' => [
                'view' => ['label' => 'Xem danh sách & chi tiết'],
                'create' => ['label' => 'Tạo mới'],
                'update' => ['label' => 'Chỉnh sửa'],
                'delete' => ['label' => 'Xóa'],
            ],
        ],
        'cloze_exercises' => [
            'label' => 'Bài chép chính tả',
            'group' => 'content',
            'permissions' => [
                'view' => ['label' => 'Xem bài chép chính tả'],
                'create' => ['label' => 'Tạo bài chép chính tả mới'],
                'update' => ['label' => 'Chỉnh sửa bài chép chính tả & VP'],
                'delete' => ['label' => 'Xóa bài chép chính tả'],
            ],
        ],
        'comments' => [
            'label' => 'Bình luận',
            'group' => 'community',
            'permissions' => [
                'view' => ['label' => 'Xem danh sách bình luận'],
                'update' => ['label' => 'Phản hồi bình luận trên trang Sửa bài nghe'],
                'delete' => ['label' => 'Xóa bình luận trên trang Sửa bài nghe'],
            ],
        ],
        'reports' => [
            'label' => 'Báo cáo vi phạm',
            'group' => 'community',
            'permissions' => [
                'view' => ['label' => 'Xem báo cáo'],
                'update' => ['label' => 'Xử lý / cập nhật trạng thái'],
            ],
        ],
        'suggestions' => [
            'label' => 'Góp ý ứng dụng',
            'group' => 'community',
            'permissions' => [
                'view' => ['label' => 'Xem góp ý'],
                'update' => ['label' => 'Phản hồi / cập nhật trạng thái'],
            ],
        ],
        'notifications' => [
            'label' => 'Thông báo app',
            'group' => 'system',
            'permissions' => [
                'view' => ['label' => 'Xem danh sách thông báo'],
                'create' => ['label' => 'Tạo & gửi thông báo'],
                'update' => ['label' => 'Chỉnh sửa thông báo'],
                'delete' => ['label' => 'Xóa thông báo'],
            ],
        ],
    ],


    'legacy_map' => [
        'manage_audios' => ['view_audios', 'create_audios', 'update_audios', 'delete_audios'],
        'approve_audios' => ['approve_audios'],
        'manage_playlists' => ['view_playlists', 'create_playlists', 'update_playlists', 'delete_playlists'],
        'manage_banners' => ['view_banners', 'create_banners', 'update_banners', 'delete_banners'],
        'manage_cloze_exercises' => ['view_cloze_exercises', 'create_cloze_exercises', 'update_cloze_exercises', 'delete_cloze_exercises'],
        'delete_comments' => ['view_comments', 'update_comments', 'delete_comments'],
        'view_reports' => ['view_reports', 'update_reports'],
        'manage_suggestions' => ['view_suggestions', 'update_suggestions'],
        'manage_notifications' => ['view_notifications', 'create_notifications', 'update_notifications', 'delete_notifications'],
    ],

];
