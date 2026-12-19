@php
    $badges = [
        'critical' => ['Critical', '#fef2f2', '#b91c1c'],
        'warning' => ['Warning', '#fffbeb', '#b45309'],
        'error' => ['Not checked', '#f3f4f6', '#4b5563'],
    ];
    $score = fn ($value) => $value === null ? '–' : number_format((float) $value, 1);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>New mail-security issues</title>
</head>
<body style="margin:0;padding:0;background-color:#111827;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">

    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#111827;min-height:100vh;">
        <tr>
            <td align="center" style="padding:48px 16px;">

                <table width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">

                    <tr>
                        <td align="center" style="padding-bottom:28px;">
                            <span style="font-size:26px;font-weight:700;color:#ffffff;letter-spacing:-0.5px;">{{ $appName }}</span>
                        </td>
                    </tr>

                    <tr>
                        <td style="background-color:#ffffff;border-radius:20px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,0.4);">
                            <table width="100%" cellpadding="0" cellspacing="0" border="0">

                                <tr>
                                    <td style="padding:36px 40px 12px;">
                                        <p style="font-size:20px;font-weight:700;color:#111827;margin:0 0 8px;">New mail-security issues</p>
                                        <p style="font-size:15px;color:#6b7280;line-height:1.7;margin:0;">
                                            Last night's check found new issues on {{ count($domains) === 1 ? 'one monitored domain' : count($domains).' monitored domains' }}.
                                        </p>
                                    </td>
                                </tr>

                                @foreach ($domains as $domain)
                                    <tr>
                                        <td style="padding:20px 40px 8px;">
                                            <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #e5e7eb;border-radius:12px;">
                                                <tr>
                                                    <td style="padding:16px 20px 8px;">
                                                        <p style="font-size:16px;font-weight:700;color:#111827;margin:0 0 4px;">{{ $domain['domain'] }}</p>
                                                        <p style="font-size:13px;color:#6b7280;margin:0;">Score {{ $score($domain['score_before']) }} &rarr; <span style="color:#374151;font-weight:600;">{{ $score($domain['score']) }}</span> out of 10</p>
                                                    </td>
                                                </tr>
                                                @foreach ($domain['issues'] as $issue)
                                                    @php [$label, $background, $colour] = $badges[$issue['severity']] ?? $badges['error']; @endphp
                                                    <tr>
                                                        <td style="padding:6px 20px;">
                                                            <span style="display:inline-block;padding:2px 8px;border-radius:6px;background-color:{{ $background }};color:{{ $colour }};font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.3px;">{{ $label }}</span>
                                                            <span style="font-size:14px;color:#374151;line-height:1.6;">{{ $issue['title'] }}</span>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                                <tr>
                                                    <td style="padding:10px 20px 16px;">
                                                        <a href="{{ $domain['url'] }}" style="color:#4f46e5;font-size:14px;font-weight:600;text-decoration:none;">Open the full check &rarr;</a>
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                @endforeach

                                <tr>
                                    <td style="padding:20px 40px 0;"></td>
                                </tr>

                                <tr>
                                    <td style="background-color:#f9fafb;border-top:1px solid #e5e7eb;padding:16px 40px;border-radius:0 0 20px 20px;">
                                        <p style="font-size:12px;color:#9ca3af;text-align:center;margin:0;line-height:1.6;">
                                            You received this because these domains are on the mail-security monitoring list of {{ $appName }}.<br />Each issue is mailed once; it is mailed again only if it goes away and comes back.
                                        </p>
                                    </td>
                                </tr>

                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding-top:24px;">
                            <p style="font-size:12px;color:#4b5563;margin:0;">&copy; {{ date('Y') }} ICTWebSolution B.V. All rights reserved.</p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>

</body>
</html>
