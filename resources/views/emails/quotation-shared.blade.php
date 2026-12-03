<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>OralCares quotation</title>
</head>
<body style="margin:0;padding:0;background:#eef1f6;font-family:Helvetica,Arial,sans-serif;color:#333a47;">
    {{-- The same stripe, wordmark and quotation blue as the quotation itself, so the email and the paper it carries read as one. --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f6;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e3e7ee;">
                    <tr>
                        <td style="padding:0;font-size:0;line-height:0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td width="50%" height="5" style="background:#12a0b5;font-size:0;line-height:0;">&nbsp;</td>
                                    <td width="30%" height="5" style="background:#3b6fe0;font-size:0;line-height:0;">&nbsp;</td>
                                    <td width="20%" height="5" style="background:#7c5cd6;font-size:0;line-height:0;">&nbsp;</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:26px 30px 0;">
                            <span style="color:#0a2540;font-size:24px;font-weight:bold;letter-spacing:-0.6px;">OralCares</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:18px 30px 30px;font-size:15px;line-height:1.6;color:#333a47;">
                            <p style="margin:0 0 16px;">Hello {{ $clientName }},</p>
                            <p style="margin:0 0 16px;">Your quotation <strong style="color:#0a2540;">{{ $quotationNumber }}</strong> is ready. You can view it and download a PDF copy using the button below.</p>
                            <p style="margin:24px 0;">
                                <a href="{{ $url }}" style="background:#2f5fd0;color:#ffffff;text-decoration:none;padding:13px 24px;border-radius:999px;font-weight:bold;display:inline-block;">View quotation</a>
                            </p>
                            <p style="margin:0 0 8px;color:#5b6475;font-size:13px;">This quotation is valid until {{ $validUntil }}. If the button does not work, copy this link into your browser:</p>
                            <p style="margin:0 0 16px;word-break:break-all;font-size:13px;"><a href="{{ $url }}" style="color:#2f5fd0;">{{ $url }}</a></p>
                            <p style="margin:0;">Reply to this email if you have any questions.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
