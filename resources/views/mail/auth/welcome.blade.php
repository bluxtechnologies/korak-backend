<x-mail::message>
# Welcome to Korak Digitals, {{ $displayName }}!

Your account has been created successfully. We're glad to have you on board — all your everyday digital services are now in one place.

<div style="background-color: #F9FAFB; border: 1px solid #E5E7EB; border-left: 4px solid #F5C400; border-radius: 5px; padding: 16px 18px; margin: 20px 0; font-size: 13px; color: #374151;">
    <div style="font-weight: 700; color: #111827; margin-bottom: 10px; font-size: 14px;">
        What you can do right away
    </div>
    <table cellpadding="0" cellspacing="0" border="0" width="100%" style="font-size: 13px;">
        <tr>
            <td style="padding: 4px 0; color: #111827; font-weight: 600;">&#8226; Fund Your Wallet:</td>
            <td style="padding: 4px 0; color: #4B5563;">Get a dedicated virtual account for instant bank transfers.</td>
        </tr>
        <tr>
            <td style="padding: 4px 0; color: #111827; font-weight: 600;">&#8226; Airtime &amp; Data:</td>
            <td style="padding: 4px 0; color: #4B5563;">Instant top-ups across all major networks.</td>
        </tr>
        <tr>
            <td style="padding: 4px 0; color: #111827; font-weight: 600;">&#8226; Virtual Numbers:</td>
            <td style="padding: 4px 0; color: #4B5563;">Receive SMS verification codes for your favorite platforms.</td>
        </tr>
        <tr>
            <td style="padding: 4px 0; color: #111827; font-weight: 600;">&#8226; Bills &amp; Utilities:</td>
            <td style="padding: 4px 0; color: #4B5563;">Pay electricity, cable TV, and more in seconds.</td>
        </tr>
    </table>
</div>

@if(!empty($username))
Your account username is **{{ $username }}**.
@endif

<x-mail::button :url="$dashboardUrl">
Go to Your Dashboard
</x-mail::button>

<x-mail::panel>
**Need help getting started?**  
You can reach our support team anytime directly from your dashboard if you have any questions about funding your wallet or using our services.
</x-mail::panel>

Thanks,<br>
The Korak Digitals Team
</x-mail::message>
