<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>OralCares quotation</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Helvetica,Arial,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">
                    <tr>
                        <td style="background:#0a2540;padding:20px 28px;">
                            <span style="color:#ffffff;font-size:18px;font-weight:bold;">OralCares</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;font-size:15px;line-height:1.6;color:#0f172a;">
                            <p style="margin:0 0 16px;">Hello {{ $clientName }},</p>
                            <p style="margin:0 0 16px;">Your quotation <strong>{{ $quotationNumber }}</strong> is ready. You can view it and download a PDF copy using the button below.</p>
                            <p style="margin:24px 0;">
                                <a href="{{ $url }}" style="background:#0a2540;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:999px;font-weight:bold;display:inline-block;">View quotation</a>
                            </p>
                            <p style="margin:0 0 8px;color:#475569;font-size:13px;">This quotation is valid until {{ $validUntil }}. If the button does not work, copy this link into your browser:</p>
                            <p style="margin:0 0 16px;word-break:break-all;font-size:13px;"><a href="{{ $url }}" style="color:#2563eb;">{{ $url }}</a></p>
                            <p style="margin:0;">Reply to this email if you have any questions.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
