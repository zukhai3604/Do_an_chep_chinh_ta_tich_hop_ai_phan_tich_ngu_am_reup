<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mã OTP - VUILE</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            line-height: 1.6;
            color: #333;
            margin: 0;
            padding: 0;
            background-color: #f5f5f5;
        }
        .container {
            max-width: 600px;
            margin: 20px auto;
            background-color: #ffffff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .header h1 {
            margin: 0;
            font-size: 28px;
        }
        .content {
            padding: 30px;
        }
        .content p {
            margin: 0 0 15px 0;
            font-size: 16px;
        }
        .otp-code {
            background-color: #f8f9fa;
            border: 2px solid #667eea;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            margin: 20px 0;
        }
        .otp-code .code {
            font-size: 36px;
            font-weight: bold;
            color: #667eea;
            letter-spacing: 5px;
            font-family: 'Courier New', monospace;
        }
        .validity {
            background-color: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 12px;
            margin: 15px 0;
            font-size: 14px;
            color: #856404;
        }
        .footer {
            background-color: #f8f9fa;
            padding: 20px;
            text-align: center;
            color: #666;
            font-size: 12px;
        }
        .warning {
            background-color: #f8d7da;
            border-left: 4px solid #dc3545;
            padding: 12px;
            margin: 15px 0;
            font-size: 14px;
            color: #721c24;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎓 VUILE</h1>
            <p>Học tiếng Anh qua chép chính tả</p>
        </div>

        <div class="content">
            <p>Xin chào,</p>

            @if($type === 'register')
                <p>Cảm ơn bạn đã đăng ký tài khoản VUILE. Để hoàn thành quá trình đăng ký, vui lòng xác nhận mã OTP bên dưới:</p>
            @elseif($type === 'forgot')
                <p>Chúng tôi nhận được yêu cầu khôi phục mật khẩu cho tài khoản VUILE của bạn. Để đặt lại mật khẩu, vui lòng sử dụng mã OTP bên dưới:</p>
            @else
                <p>Mã OTP của bạn:</p>
            @endif

            <div class="otp-code">
                <div class="code">{{ $otp }}</div>
            </div>

            <div class="validity">
                ⏱️ <strong>Mã này có hiệu lực trong 5 phút</strong>
            </div>

            @if($type === 'forgot')
                <div class="warning">
                    ⚠️ Nếu bạn không yêu cầu khôi phục mật khẩu, vui lòng bỏ qua email này. Tài khoản của bạn vẫn an toàn.
                </div>
            @else
                <div class="warning">
                    ⚠️ Nếu bạn không yêu cầu đăng ký, vui lòng bỏ qua email này.
                </div>
            @endif

            <p style="margin-top: 25px; font-size: 14px; color: #666;">
                Nếu bạn gặp bất kỳ vấn đề nào, vui lòng liên hệ với đội hỗ trợ của chúng tôi.
            </p>

            <p style="margin-top: 25px;">
                Trân trọng,<br>
                <strong>Đội ngũ VUILE</strong>
            </p>
        </div>

        <div class="footer">
            <p>© 2026 VUILE - Học tiếng Anh qua chép chính tả. All rights reserved.</p>
            <p>Nếu bạn không muốn nhận email từ chúng tôi, vui lòng <a href="#" style="color: #667eea; text-decoration: none;">hủy đăng ký</a></p>
        </div>
    </div>
</body>
</html>
