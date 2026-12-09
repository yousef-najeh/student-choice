<?php

use App\Core\Env;

/*
 * The chat assistant (the chat button on the student pages). The AI is called
 * from the server, so the key never reaches the browser.
 *
 * Fill in one key in .env. If both are set, Gemini is used. With neither,
 * the chat says it isn't turned on and the rest of the site works as usual.
 */
return [
    // Google Gemini: a key from Google AI Studio (aistudio.google.com). Has a free tier.
    'gemini' => [
        'api_key' => Env::get('GEMINI_API_KEY'),
        'model' => Env::get('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
        // Tried when the main model is overloaded ("high demand"), which happens on the free tier.
        'fallback_model' => Env::get('GEMINI_FALLBACK_MODEL', 'gemini-flash-lite-latest'),
    ],

    // Anthropic Claude: a key from the Claude Console (platform.claude.com).
    'claude' => [
        'api_key' => Env::get('ANTHROPIC_API_KEY'),
        'model' => Env::get('CLAUDE_MODEL', 'claude-haiku-5-5'),
    ],

    // Messages each student can send per day (UTC). 0 means no limit.
    'daily_limit' => (int) Env::get('CHAT_DAILY_LIMIT', 50),
];
