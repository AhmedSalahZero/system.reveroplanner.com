<?php

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Subscription thresholds
//
//  Used by CompanySubscriptionService (remaining-days / expiring-soon
//  logic) and CompanyController's subscription_duration_months
//  validation. vero-property has an equivalent config/subscription.php
//  that CompanySubscriptionService was ported from, but only app/ and
//  resources/ were shared (per our "what to share" rule), so these
//  values are set fresh here rather than copied — sensible defaults,
//  not a guess at vero's actual numbers. Adjust freely; nothing else
//  depends on these being any particular value.
// ══════════════════════════════════════════════════════════════════

return [

    // A subscription within this many days of its end date is
    // flagged "expiring soon" (see CompanySubscriptionService::isExpiringSoon).
    'warning_days' => 30,

    // Bounds on the "Subscription Duration (Months)" field.
    'min_duration_months' => 1,
    'max_duration_months' => 60,

];
