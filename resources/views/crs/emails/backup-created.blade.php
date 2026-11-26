<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Backup Successful</title>
    <style>
        /* Smooth hover scale effect for modern email clients */
        .backup-btn {
            transition: transform 0.2s ease-in-out, background-color 0.2s ease-in-out !important;
        }

        .backup-btn:hover {
            transform: scale(1.03) !important;
            background-color: #facc15 !important;
            /* Slightly brighter amber/yellow on hover */
        }
    </style>
</head>

<body
    style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #fdfbf6; margin: 0; padding: 40px 10px;">
    <!-- Increased max-width for a wider card look -->
    <div
        style="max-width: 680px; margin: 0 auto; background-color: #ffffff; border-radius: 16px; border: 1px solid #f1f1e8; overflow: hidden; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);">

        <!-- Header -->
        <div style="background-color: #18181b; padding: 32px 36px; border-bottom: 4px solid #eab308;">
            <div
                style="display: inline-block; background-color: rgba(234, 179, 8, 0.2); color: #facc15; padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 12px;">
                CRS System Automation
            </div>
            <h1 style="color: #ffffff; font-size: 22px; font-weight: 700; margin: 0;">Database Backup Successful</h1>
        </div>

        <!-- Body Content -->
        <div style="padding: 36px;">
            <p style="color: #52525b; font-size: 15px; line-height: 1.5; margin-top: 0; margin-bottom: 24px;">
                A new database backup has been successfully generated and securely stored in your application system.
            </p>

            <!-- Metrics Card -->
            <div
                style="background-color: #fcfbf7; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; margin-bottom: 28px;">
                <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
                    <tr>
                        <td style="padding: 10px 0; color: #71717a; font-weight: 500; width: 35%;">File Name</td>
                        <td
                            style="padding: 10px 0; color: #18181b; font-weight: 700; font-family: monospace; font-size: 13px;">
                            {{ $filename }}</td>
                    </tr>
                    <tr style="border-top: 1px solid #f1f1f0;">
                        <td style="padding: 10px 0; color: #71717a; font-weight: 500;">File Size</td>
                        <td style="padding: 10px 0; color: #18181b; font-weight: 700;">{{ $size }}</td>
                    </tr>
                    <tr style="border-top: 1px solid #f1f1f0;">
                        <td style="padding: 10px 0; color: #71717a; font-weight: 500;">Created At</td>
                        <td style="padding: 10px 0; color: #18181b; font-weight: 600;">{{ $createdAt }}</td>
                    </tr>
                    <tr style="border-top: 1px solid #f1f1f0;">
                        <td style="padding: 10px 0; color: #71717a; font-weight: 500;">Trigger Type</td>
                        <td style="padding: 10px 0;">
                            <span
                                style="display: inline-block; padding: 3px 10px; font-size: 12px; font-weight: 700; border-radius: 6px; background-color: {{ $type === 'Manual' ? '#fef08a' : '#fef3c7' }}; color: #854d0e;">
                                {{ $type }} Backup
                            </span>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Call to Action Button with Hover Class -->
            <div style="text-align: center;">
                <a href="{{ config('app.url') }}/admin/backup-manager" class="backup-btn"
                    style="display: inline-block; background-color: #eab308; color: #000000; text-decoration: none; padding: 12px 28px; border-radius: 8px; font-weight: 700; font-size: 14px; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);">
                    Open Backup Manager &rarr;
                </a>
            </div>
        </div>

        <!-- Footer -->
        <div style="background-color: #fcfbf7; padding: 20px 36px; border-top: 1px solid #f1f1f0; text-align: center;">
            <p style="color: #a1a1aa; font-size: 12px; margin: 0; font-weight: 500;">
                Sent automatically by <strong>{{ config('app.name', 'CRS Dashboard') }}</strong> • System Notification
            </p>
        </div>

    </div>
</body>

</html>
