<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Throwable;

final class AskSummary
{
    public function generate(string $question, array $answers): ?string
    {
        $model = config('sahodcheck.ask.model');
        $key = config('sahodcheck.groq_key');
        if (! config('sahodcheck.ask.enabled') || ! $key || ! $model || ! $answers) {
            return null;
        }
        $filipino = preg_match('/\b(magkano|ano|ang|ng|sa|kumpara|ihambing|ipaliwanag|sahod|sweldo|edukasyon|kalusugan|badyet|implasyon|inflasyon|palitan)\b/', $question);
        $explain = preg_match('/\b(explain|means?|meaning|ipaliwanag|ibig sabihin)\b/', $question);
        // Exact exchange-rate lookups stay numeric; explicit explain requests may use the configured model.
        if (count($answers) === 1 && ($answers[0]['path'] ?? null) === '/exchange' && ! $explain) {
            return null;
        }
        // A short direct lookup already fits on a single card.
        if (count($answers) === 1 && ! $filipino && ! $explain && str_word_count($question) <= 3) {
            return null;
        }
        $facts = [];
        foreach ($answers as $answer) {
            $fact = trim($answer['title'].' · '.$answer['text']);
            // Keep legal category boundaries verbatim even when a model could paraphrase them.
            if ($answer['stale'] || str_starts_with($answer['source'], 'NWPC ') || mb_strlen($fact) > 240 || preg_match('~https?://|www\.~i', $fact)) {
                return null;
            }
            $facts[] = $fact;
        }
        // Only controlled intent and public fields cross the process boundary.
        $compare = count($facts) > 1 && count(array_unique(array_column($answers, 'path'))) === 1;
        $input = json_encode([
            'language' => $filipino ? 'Filipino' : 'English',
            'task' => $explain ? 'explain' : ($compare ? 'compare' : 'summarize'),
            'facts' => $facts,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $cacheKey = 'ask:v1:'.hash('sha256', $model.'|'.$input);
        try {
            $cached = Cache::get($cacheKey);
            if (is_string($cached)) {
                return $cached ?: null;
            }
            if (Cache::has('ask:cooldown') || ! $this->reserve($cacheKey)) {
                return null;
            }
            $result = Process::timeout(8)->env([
                'PYTHONUTF8' => '1', 'GROQ_API_KEY' => $key, 'ASK_GROQ_MODEL' => $model,
            ])->input($input)->run([config('sahodcheck.python'), base_path('../../services/ingestion/ask.py')]);
            $data = $result->successful() ? json_decode($result->output(), true) : null;
            $summary = $data['summary'] ?? null;
            if (! is_string($summary) || trim($summary) === '' || mb_strlen($summary) > 420) {
                if (! $result->successful() || ($data['unavailable'] ?? false)) {
                    Cache::put('ask:cooldown', true, 60);
                }

                return null;
            }
            Cache::put($cacheKey, $summary, now()->addDay());

            return $summary;
        } catch (Throwable) {
            // Optional provider failures must never take the cited records offline.
            return null;
        }
    }

    private function reserve(string $cacheKey): bool
    {
        // Serialize only the reservation. Concurrent duplicates get the cards immediately.
        return Cache::lock('ask:reserve', 5)->get(function () use ($cacheKey) {
            $now = now('Asia/Manila');
            $day = 'ask:calls:'.$now->toDateString();
            $calls = Cache::get($day, 0);
            if ($calls >= config('sahodcheck.ask.daily_calls') || ! Cache::add($cacheKey, '', 120)) {
                return false;
            }

            return Cache::put($day, $calls + 1, $now->addDay()->startOfDay());
        });
    }
}
