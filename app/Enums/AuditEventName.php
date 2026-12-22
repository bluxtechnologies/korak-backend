<?php

namespace App\Enums;

enum AuditEventName: string
{
    // Authentication events (Doc 12 §2)
    case AUTH_REGISTERED = 'auth.registered';
    case AUTH_LOGIN_SUCCESS = 'auth.login_success';
    case AUTH_LOGIN_FAILED = 'auth.login_failed';
    case AUTH_LOCKOUT = 'auth.lockout';
    case AUTH_LOGOUT = 'auth.logout';
    case AUTH_PASSWORD_RESET_REQUESTED = 'auth.password_reset_requested';
    case AUTH_PASSWORD_RESET_COMPLETED = 'auth.password_reset_completed';
    case AUTH_PASSWORD_CHANGED = 'auth.password_changed';

    // Device events (Doc 12 §2)
    case DEVICE_CHALLENGE_ISSUED = 'device.challenge_issued';
    case DEVICE_VERIFICATION_SUCCESS = 'device.verification_success';
    case DEVICE_VERIFICATION_FAILED = 'device.verification_failed';
    case DEVICE_TRUSTED = 'device.trusted';
    case DEVICE_REVOKED = 'device.revoked';
    case DEVICE_REVOKED_ALL = 'device.revoked_all';

    // Profile & Session events (Doc 12 §2 & Roadmap B11)
    case PROFILE_UPDATED = 'profile.updated';
    case SESSION_REVOKED = 'session.revoked';
    case SESSION_REVOKED_OTHER = 'session.revoked_other';

    // Money, Ledger & Reconciliation events (Doc 12 §2, Doc 14 §7 & Roadmap B14/B16)
    case BILL_RECONCILED = 'bill.reconciled';
    case FUNDING_RECONCILED = 'funding.reconciled';
    case WALLET_INTEGRITY_MISMATCH = 'wallet.integrity_mismatch';

    // Admin management events (Doc 12 §2 & Doc 13)
    case ADMIN_CREATED = 'admin.created';
    case ADMIN_UPDATED = 'admin.updated';
    case ADMIN_STATUS_TOGGLED = 'admin.status_toggled';
    case ADMIN_PASSWORD_RESET_SENT = 'admin.password_reset_sent';
    case ADMIN_DELETED = 'admin.deleted';

    // SMS activation & configuration events
    case SMS_SETTINGS_UPDATED = 'sms.settings_updated';
    case SMS_ACTIVATION_PURCHASED = 'sms.activation_purchased';
    case SMS_ACTIVATION_COMPLETED = 'sms.activation_completed';
    case SMS_ACTIVATION_CANCELLED = 'sms.activation_cancelled';

    // Disposable email activation & configuration events
    case EMAIL_SETTINGS_UPDATED = 'email.settings_updated';
    case EMAIL_ACTIVATION_PURCHASED = 'email.activation_purchased';
    case EMAIL_ACTIVATION_COMPLETED = 'email.activation_completed';
    case EMAIL_ACTIVATION_CANCELLED = 'email.activation_cancelled';
    case EMAIL_ACTIVATION_REORDERED = 'email.activation_reordered';

    // VPN & Deliverable events (Roadmap B18)
    case VPN_ORDER_CREATED = 'vpn.order_created';
    case VPN_ORDER_COMPLETED = 'vpn.order_completed';
    case VPN_ORDER_FAILED = 'vpn.order_failed';
    case VPN_ORDER_REFUNDED = 'vpn.order_refunded';
    case VPN_DELIVERABLE_REVEALED = 'vpn.deliverable_revealed';
    case VPN_STOCK_ADDED = 'vpn.stock_added';
    case VPN_SETTINGS_UPDATED = 'vpn.settings_updated';
}
