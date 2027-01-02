<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\MedlinePlus;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The health topics MedlinePlus Connect gives for a code, as Find-a-Doc prints them
 * (UAMS-Web/aether-clinical#648).
 *
 * A page never waits on the service: it prints the last good answer, or nothing, and the service is
 * asked after the response is sent. An answer is asked for again once it is a day old, and is kept
 * until a newer good one replaces it.
 */
final class MedlinePlusTopics
{
    private const string URL = 'https://connect.medlineplus.gov/service';

    /** The code systems MedlinePlus Connect knows each type by. */
    private const array SYSTEMS = [
        'icd' => '2.16.840.1.113883.6.90',
        'ndc' => '2.16.840.1.113883.6.69',
        'lonic' => '2.16.840.1.113883.6.1',
    ];

    private const int FRESH_SECONDS = 86400;

    /** How long a failed or running request holds off the next one. */
    private const int RETRY_SECONDS = 600;

    public function __construct(private readonly SummaryHtml $html) {}

    /**
     * The topics kept for a code, asking for them after the response when there are none or they are old.
     *
     * @return list<array{title: string, summary: string, url: string}>
     */
    public function for(string $type, string $code): array
    {
        $code = trim($code);

        if (! isset(self::SYSTEMS[$type]) || $code === '') {
            return [];
        }

        $key = 'aether-clinical.medlineplus.'.hash('sha256', $type.'|'.$code);
        $kept = Cache::get($key);
        $topics = \is_array($kept) ? $kept['topics'] ?? [] : [];
        $fetched = \is_array($kept) && \is_int($kept['fetched'] ?? null) ? $kept['fetched'] : 0;

        if (now()->getTimestamp() - $fetched >= self::FRESH_SECONDS && Cache::add($key.'.asked', true, self::RETRY_SECONDS)) {
            dispatch(function () use ($type, $code, $key): void {
                $this->refresh($type, $code, $key);
            })->afterResponse();
        }

        /** @var list<array{title: string, summary: string, url: string}> $topics */
        return $topics;
    }

    /**
     * Ask the service and keep its answer. A failure keeps what was there.
     */
    private function refresh(string $type, string $code, string $key): void
    {
        try {
            $response = Http::timeout(10)->acceptJson()->get(self::URL, [
                'mainSearchCriteria.v.cs' => self::SYSTEMS[$type],
                'mainSearchCriteria.v.c' => $code,
                'knowledgeResponseType' => 'application/json',
            ])->throw();

            $feed = $response->json('feed');

            // An answer that is not a feed is a failure, not a code with no topics
            if (! \is_array($feed)) {
                return;
            }

            Cache::forever($key, ['fetched' => now()->getTimestamp(), 'topics' => $this->topics($feed['entry'] ?? [])]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * The entries that link to MedlinePlus, as WordPress picks them.
     *
     * @return list<array{title: string, summary: string, url: string}>
     */
    private function topics(mixed $entries): array
    {
        $topics = [];

        foreach (\is_array($entries) ? $entries : [] as $entry) {
            $url = data_get($entry, 'link.href') ?? data_get($entry, 'link.0.href');

            if (! \is_string($url) || ! str_starts_with($url, 'https://medlineplus.gov/')) {
                continue;
            }

            $title = data_get($entry, 'title._value');
            $summary = data_get($entry, 'summary._value');

            $topics[] = [
                'title' => \is_string($title) ? $title : '',
                'summary' => $this->html->clean(\is_string($summary) ? $summary : ''),
                'url' => $url,
            ];
        }

        return $topics;
    }
}
