<?php

return [

    // ── Laravel framework defaults ──────────────────────────────
    'failed'   => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    // ── Registration ────────────────────────────────────────────
    'registration_complete' => 'Registration complete. You can now sign in.',

    // ── Password reset / confirm ────────────────────────────────
    'password_confirmed'   => 'Please confirm your password matches.',
    'password_reset_done'  => 'Your password has been reset. Welcome back.',
    'reset_link_sent'      => 'If an account exists for that email, a password reset link has been sent.',
    'reset_email_not_found'=> "We couldn't find an account with that email address.",

    // ── Email verification (OTP code) ───────────────────────────
    'verification_required'           => 'Please verify your email address to continue.',
    'verification_required_code_sent' => 'Please verify your email address — a code has been sent to you.',
    'verification_code_invalid'       => 'That code is incorrect. Please try again.',
    'verification_code_expired'       => 'That code has expired. Please request a new one.',
    'verification_code_locked'        => 'Too many incorrect attempts. Please request a new code.',
    'verification_already_verified'   => 'This email address is already verified.',
    'verification_email_not_found'    => "We couldn't find an account with that email address.",

];
