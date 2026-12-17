<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>Welcome to Kroo</title>
    <style>
        body, table, td, p, h1, h2, a {
            -webkit-text-size-adjust: 100%;
            text-size-adjust: 100%;
        }
        @@media only screen and (max-width: 480px) {
            .content { padding: 20px 16px 24px !important; }
            .greeting { font-size: 22px !important; line-height: 28px !important; margin-bottom: 12px !important; }
            .copy { font-size: 14px !important; line-height: 21px !important; }
            .security { font-size: 19px !important; line-height: 25px !important; }
            .verify { font-size: 12px !important; line-height: 18px !important; letter-spacing: 1px !important; padding: 12px 16px !important; }
            .footer { padding: 16px 6px !important; }
            .footer, .footer a, .footer p { font-size: 12px !important; line-height: 18px !important; }
            .separator { padding: 0 2px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#f8f0e5;-webkit-text-size-adjust:100%;text-size-adjust:100%;">
<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">
    <tr><td align="center">
        <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="max-width:680px;background-color:#f8f0e5;">
            <tr>
                <td bgcolor="#002d24">
                    <img src="{{ $message->embed(resource_path('views/emails/assets/welcome-header.jpg')) }}"
                         width="680" alt="Kroo — Collect the world. Welcome to Kroo. The world is yours to collect."
                         style="display:block;width:100%;height:auto;border:0;color:#fff6e9;font:22px Georgia,serif;">
                </td>
            </tr>
            <tr>
                <td class="content" align="center" style="padding:28px 40px 44px;color:#041e19;font:16px/23px Georgia,'Times New Roman',serif;">
                    <h1 class="greeting" style="margin:0 0 16px;font-size:33px;line-height:40px;font-weight:normal;overflow-wrap:anywhere;word-break:break-word;">Welcome, {{ $firstName }}!</h1>
                    <p class="copy" style="margin:0;font-size:16px;line-height:23px;">Your Kroo journey has begun. Track your travels, collect passport stamps, discover new destinations and turn every adventure into a lasting part of your story.</p>
                    <img src="{{ $message->embed(resource_path('views/emails/assets/welcome-divider.jpg')) }}"
                         width="566" alt="" style="display:block;width:100%;max-width:566px;height:auto;border:0;margin:26px auto 18px;">
                    <h2 class="security" style="margin:0 0 8px;font-size:29px;line-height:36px;font-weight:normal;font-style:italic;">Keep your Passport secure.</h2>
                    <p class="copy" style="margin:0 0 24px;font-size:16px;line-height:23px;">Verify your email address to protect your account and access your travels from any device.</p>
                    <a class="verify" href="{{ $verificationUrl }}" style="display:inline-block;padding:13px 30px;border:2px solid #b36b24;border-radius:30px;color:#03251f;font:bold 13px/18px Arial,sans-serif;letter-spacing:3px;text-decoration:none;white-space:nowrap;">VERIFY MY EMAIL &nbsp;→</a>
                </td>
            </tr>
            <tr>
                <td class="footer" align="center" bgcolor="#002d24" style="padding:20px 12px 26px;color:#fff8ee;font:13px/20px Georgia,'Times New Roman',serif;">
                    <a href="mailto:support@krootravel.com" style="color:#fff8ee;text-decoration:none;">Help Center</a>
                    <span class="separator" style="padding:0 16px;color:#cf8b45;">|</span>
                    <a href="{{ route('website.privacy') }}" style="color:#fff8ee;text-decoration:none;">Privacy Policy</a>
                    <span class="separator" style="padding:0 16px;color:#cf8b45;">|</span>
                    <a href="{{ route('website.terms') }}" style="color:#fff8ee;text-decoration:none;">Terms of Service</a>
                    <p style="margin:8px 0 0;">&copy; {{ now()->year }} Kroo. All rights reserved.</p>
                </td>
            </tr>
        </table>
    </td></tr>
</table>
</body>
</html>
