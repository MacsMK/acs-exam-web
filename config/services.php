<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'fcm' => [
        'enabled' => (bool) env('FCM_ENABLED', false),
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials' => env('FCM_CREDENTIALS_PATH'),
        'timeout' => (int) env('FCM_TIMEOUT', 10),
    ],

    'ai' => [
        'driver' => env('AI_EVALUATOR_DRIVER', 'gemini'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', env('AI_API_KEY')),
        'model' => env('GEMINI_MODEL', \App\Services\Ai\GeminiAiEvaluator::DEFAULT_MODEL),
        'timeout' => (int) env('GEMINI_TIMEOUT', 15),
        'circuit_failure_threshold' => (int) env('GEMINI_CIRCUIT_FAILURE_THRESHOLD', 3),
        'circuit_cooldown_seconds' => (int) env('GEMINI_CIRCUIT_COOLDOWN_SECONDS', 60),
    ],

    'sep_cedula' => [
        'driver' => env('SEP_CEDULA_DRIVER', 'manual'),
        'api_url' => env('SEP_CEDULA_API_URL'),
        'api_key' => env('SEP_CEDULA_API_KEY'),
        'timeout' => (int) env('SEP_CEDULA_TIMEOUT', 10),
    ],

    'teacher_evidence' => [
        'url' => env('TEACHER_EVIDENCE_SCANNER_URL', 'http://evidence-scanner:8080'),
        'timeout' => (int) env('TEACHER_EVIDENCE_SCANNER_TIMEOUT', 60),
    ],

    'payment_gateway' => [
        'driver' => env('PAYMENT_GATEWAY_DRIVER', 'simulated'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
