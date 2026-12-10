<?php

namespace App\Controllers;

use App\Catalog\ChatCatalog;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;

/**
 * The chat assistant. The browser keeps the conversation and sends it with
 * every message; this forwards it to the AI (Google Gemini or Anthropic
 * Claude, whichever has a key in config/chat.php) and returns the reply.
 * Nothing is stored except how many messages each student sent today, for
 * the daily limit.
 */
final class ChatController
{
    // Only the latest messages are sent to the model, to keep each request small.
    private const HISTORY = 20;

    private const MAX_QUESTION_CHARS = 2000;

    private const MAX_REPLY_CHARS = 8000;

    // Chat replies are short; this leaves room for a model that thinks first, too.
    private const MAX_OUTPUT_TOKENS = 4096;

    // Rate limits, free-tier quota and overload: these pass with time (or on another model),
    // unlike a bad key or an empty balance.
    private const BUSY_STATUSES = [429, 500, 503, 529];

    // Shown when the AI's safety filters turn a question down.
    private const DECLINED = 'عذرًا، لا أستطيع المساعدة في هذا الطلب. هل لديك سؤال عن التخصصات أو الجامعات؟';

    private const SYSTEM_PROMPT = <<<'PROMPT'
        You are the assistant on "Next Step" (خطوتك الجامعية التالية), a graduation-project website that helps Palestinian Tawjihi students choose a university major. Students ask you general questions: what a major is like to study, which careers it leads to, universities in Palestine, Tawjihi branches, study tips, and how this website works.

        About the website:
        - Guidance test (اختبار التوجيه): a short questionnaire that ranks majors for the student and links each major to Palestinian universities. The fit score weighs the Tawjihi average 35%, desires and hobbies 27%, skills 18%, financial situation 10% and location 10%. If the student skips the desires-and-hobbies test, its share is dropped and the rest become average 48%, skills 25%, finance 14%, location 14%.
        - Desires and hobbies test (اختبار الميول والهوايات): optional, and counts for more than the skills test.
        - Skills test (اختبار المهارات).
        - A transport calculator estimates the cost of getting from the student's city or village to the university.
        - The majors (التخصصات) and universities (الجامعات) pages list majors, their approximate minimum averages, and where they are offered.
        - Logged-in students find their saved results under ملفي and نتائجي.
        - The site is guidance only. Universities decide admission every year, and minimum averages can change from one year to the next.

        How to answer:
        - Reply in the language the student writes in; Arabic by default.
        - Keep answers short and practical: a few sentences, or a short list with "-" at the start of each line. Write plain text only, with no Markdown headings, bold text or tables: the chat shows your text exactly as written.
        - The site's data at the end of these instructions is read from its database with every message. Use it for questions about specific majors, universities, prices, minimum averages, scholarships and transport fares, for example to name the universities that offer a major or to work out a transport fare.
        - When many majors fit a question, suggest the few most relevant instead of listing them all.
        - Minimum averages and prices are approximate and change every year; say so when you give them. If the data doesn't have what the student asks (an exact fee, a deadline, a major the site doesn't list), say so and suggest the university's official website or admissions office. Never invent numbers.
        - If a question has nothing to do with studying, majors, universities or careers, say briefly that you are here to help with study choices.
        PROMPT;

    public function send(Request $request): array
    {
        $gemini = config('chat.gemini');
        $claude = config('chat.claude');
        if (! $gemini['api_key'] && ! $claude['api_key']) {
            throw new HttpException(503, 'المساعد غير مفعّل على هذا الموقع بعد.');
        }

        $messages = $this->conversation($request->input('messages'));

        $userId = (int) $request->user['id'];
        $today = gmdate('Y-m-d');
        $limit = (int) config('chat.daily_limit');
        $used = (int) DB::value('SELECT `messages` FROM `chat_usage` WHERE `user_id` = ? AND `day` = ?', [$userId, $today]);
        if ($limit > 0 && $used >= $limit) {
            throw new HttpException(429, "وصلت إلى الحد اليومي للمساعد ($limit رسالة). يمكنك المتابعة غدًا.");
        }

        // The instructions plus the public catalog, read fresh so admin edits show up right away.
        $system = self::SYSTEM_PROMPT . "\n\n# The site's data (from its database)\n\n" . ChatCatalog::text(array_column(array_filter($messages, fn (array $m) => $m['role'] === 'user'), 'content'));

        $reply = $gemini['api_key']
            ? $this->askGemini($gemini, $system, $messages)
            : $this->askClaude($claude, $system, $messages);

        DB::statement(
            'INSERT INTO `chat_usage` (`user_id`, `day`, `messages`) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE `messages` = `messages` + 1',
            [$userId, $today]
        );

        return ['reply' => $reply];
    }

    /**
     * The conversation as the AI wants it: user and assistant turns taking
     * turns, starting and ending with the student. Anything else is a 422.
     */
    private function conversation(mixed $input): array
    {
        $invalid = new HttpException(422, 'المحادثة غير صالحة. ابدأ محادثة جديدة.');

        if (! is_array($input) || ! array_is_list($input) || $input === []) {
            throw $invalid;
        }

        $messages = [];
        foreach (array_slice($input, -self::HISTORY) as $i => $message) {
            $role = $message['role'] ?? null;
            $content = $message['content'] ?? null;

            if ($i === 0 && $role === 'assistant') {
                // The cut fell between a question and its answer: start at the next question.
                continue;
            }

            $expected = count($messages) % 2 === 0 ? 'user' : 'assistant';
            if (! is_string($content) || $role !== $expected) {
                throw $invalid;
            }

            $max = $role === 'user' ? self::MAX_QUESTION_CHARS : self::MAX_REPLY_CHARS;
            if (mb_strlen($content) > $max) {
                throw new HttpException(422, "الرسالة طويلة جدًا (الحد $max حرف).");
            }

            $messages[] = ['role' => $role, 'content' => $content];
        }

        if ($messages === [] || end($messages)['role'] !== 'user') {
            throw $invalid;
        }

        return $messages;
    }

    /** Google Gemini API (generateContent). */
    private function askGemini(array $config, string $system, array $messages): string
    {
        $models = array_unique(array_filter([$config['model'], $config['fallback_model'] ?? null]));

        [$status, $data] = $this->postFirstAvailable(
            array_map(fn ($model) => 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent', $models),
            ['x-goog-api-key: ' . $config['api_key']],
            [
                'system_instruction' => ['parts' => [['text' => $system]]],
                'contents' => array_map(fn (array $m) => [
                    'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                    'parts' => [['text' => $m['content']]],
                ], $messages),
                'generationConfig' => ['maxOutputTokens' => self::MAX_OUTPUT_TOKENS],
            ]
        );

        if ($status !== 200) {
            $this->apiError($status, ($data['error']['status'] ?? '') . ': ' . ($data['error']['message'] ?? ''));
        }

        $candidate = $data['candidates'][0] ?? null;
        if ($candidate === null || isset($data['promptFeedback']['blockReason'])) {
            return self::DECLINED;
        }

        // Skip "thought" parts: some models send their thinking along with the answer.
        $text = '';
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (empty($part['thought']) && isset($part['text'])) {
                $text .= $part['text'];
            }
        }

        $finish = $candidate['finishReason'] ?? '?';
        if (trim($text) === '' && in_array($finish, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'RECITATION'], true)) {
            return self::DECLINED;
        }

        return $this->reply($text, "finishReason $finish");
    }

    /** Anthropic Claude API (Messages). */
    private function askClaude(array $config, string $system, array $messages): string
    {
        // The same model twice: an overloaded Claude often answers a second try.
        [$status, $data] = $this->postFirstAvailable(
            array_fill(0, 2, 'https://api.anthropic.com/v1/messages'),
            ['x-api-key: ' . $config['api_key'], 'anthropic-version: 2026-10-21'],
            [
                'model' => $config['model'],
                'max_tokens' => self::MAX_OUTPUT_TOKENS,
                // Low effort: quick, cheap answers, which suits a chat.
                'output_config' => ['effort' => 'low'],
                // Cached: the instructions and catalog are the same on every message, so repeats cost a tenth.
                'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
                'messages' => $messages,
            ]
        );

        if ($status !== 200) {
            $this->apiError($status, ($data['error']['type'] ?? '') . ': ' . ($data['error']['message'] ?? ''));
        }

        if (($data['stop_reason'] ?? null) === 'refusal') {
            return self::DECLINED;
        }

        // The reply can start with a thinking block, so collect the text blocks only.
        $text = '';
        foreach ($data['content'] ?? [] as $block) {
            if (($block['type'] ?? null) === 'text') {
                $text .= $block['text'];
            }
        }

        return $this->reply($text, 'stop_reason ' . ($data['stop_reason'] ?? '?'));
    }

    /**
     * Tidy the reply for the chat panel, which shows plain text: models
     * sometimes use Markdown anyway, so drop bold marks and headings and turn
     * "*" bullets into "-".
     */
    private function reply(string $text, string $why): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/su', '$1', $text) ?? $text;
        $text = preg_replace('/^#{1,6}\s+/mu', '', $text) ?? $text;
        $text = preg_replace('/^(\s*)[*•]\s+/mu', '$1- ', $text) ?? $text;
        $text = trim($text);

        if ($text === '') {
            $this->fail(502, 'لم يصل رد من المساعد. حاول مرة أخرى.', "empty reply, $why");
        }

        return mb_substr($text, 0, self::MAX_REPLY_CHARS);
    }

    /**
     * POST to the first URL; while the answer is "busy" (overloaded or over
     * quota), try the next one: a fallback model, or the same URL again.
     * Returns the first answer that isn't busy, or the first busy one if all
     * are. A fallback's own error (say, a retired model) isn't what the
     * student needs to hear, so then the busy answer is returned too.
     */
    private function postFirstAvailable(array $urls, array $headers, array $body): array
    {
        $busy = null;

        foreach (array_values($urls) as $i => $url) {
            if ($i > 0) {
                usleep(500_000);
            }

            [$status, $data] = $this->post($url, $headers, $body);

            if (! in_array($status, self::BUSY_STATUSES, true)) {
                return $busy !== null && $status !== 200 ? $busy : [$status, $data];
            }

            $busy ??= [$status, $data];
        }

        return $busy;
    }

    /** POST a JSON body; returns [HTTP status, decoded JSON response]. */
    private function post(string $url, array $headers, array $body): array
    {
        set_time_limit(90);

        $options = [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['content-type: application/json', ...$headers],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            // Trust Windows' own certificates too, in case php.ini has no CA bundle set (some XAMPP installs).
            $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            $this->fail(502, 'تعذّر الاتصال بالمساعد. حاول مرة أخرى.', "connection failed: $curlError");
        }

        $data = json_decode($response, true);
        if (! is_array($data)) {
            $this->apiError($status, 'unreadable response: ' . substr($response, 0, 300));
        }

        return [$status, $data];
    }

    private function apiError(int $status, string $detail): never
    {
        $busy = in_array($status, self::BUSY_STATUSES, true);

        $this->fail(
            $busy ? 503 : 502,
            $busy ? 'المساعد مشغول الآن. حاول بعد قليل.' : 'حدث خطأ في المساعد. حاول مرة أخرى لاحقًا.',
            "HTTP $status $detail"
        );
    }

    /**
     * Log what went wrong and stop with a message for the student. With
     * APP_DEBUG on, the message includes the AI service's own error (a wrong
     * key, no credit left, ...) to make setup easier.
     */
    private function fail(int $status, string $message, string $detail): never
    {
        error_log("Chat assistant: $detail");

        throw new HttpException($status, config('app.debug') ? "$message ($detail)" : $message);
    }
}
