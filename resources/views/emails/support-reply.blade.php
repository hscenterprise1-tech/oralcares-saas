<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>OralCares Support</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f1f5f9;font-family:Helvetica,Arial,sans-serif;color:#0f172a;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:28px;font-size:15px;line-height:1.6;">
        <p style="margin:0 0 16px;">Hello {{ $ticket->reporter_name ?: 'there' }},</p>
        <p style="margin:0 0 16px;white-space:pre-line;">{{ $reply }}</p>
        <p style="margin:0 0 16px;">{{ $agent->name }}<br>OralCares Support</p>
        <p style="margin:0;padding-top:16px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">
            About your request {{ $ticket->reference }}: {{ $ticket->subject }}. Reply to this email to answer.
        </p>
    </div>
</body>
</html>
