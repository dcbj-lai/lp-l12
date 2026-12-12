@props(['title'])
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f4f4f5;color:#27272a;font-family:Arial,Helvetica,sans-serif;line-height:1.6;-webkit-text-size-adjust:100%">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5"><tr><td align="center" style="padding:24px 12px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#ffffff;border:1px solid #e4e4e7;border-radius:12px;overflow:hidden;table-layout:fixed">
        <tr><td style="padding:20px 24px;background:#9e1d20;color:#ffffff;font-size:14px;font-weight:bold">LIFE Portal · Facilities Reservations</td></tr>
        <tr><td style="padding:24px;font-size:14px;overflow-wrap:anywhere;word-break:break-word">
            <h1 style="margin:0 0 20px;font-size:23px;line-height:1.3;color:#18181b">{{ $title }}</h1>
            {{ $slot }}
        </td></tr>
        <tr><td style="padding:18px 24px;border-top:1px solid #e4e4e7;font-size:12px;color:#71717a">For questions or concerns, contact <a href="mailto:events.facilities@life.edu.ph" style="color:#9e1d20">events.facilities@life.edu.ph</a>.<br>LIFE Facilities Team</td></tr>
    </table>
</td></tr></table>
</body></html>
