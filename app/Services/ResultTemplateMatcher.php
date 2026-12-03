<?php

namespace App\Services;

use Illuminate\Support\Collection;

class ResultTemplateMatcher
{
    /**
     * Common clinical boilerplate words excluded when scoring name/heading overlap.
     *
     * @var array<int, string>
     */
    protected const STOP_WORDS = [
        'test', 'tests', 'panel', 'profile', 'screen', 'screening', 'report',
        'examination', 'view', 'views', 'routine', 'general', 'scan', 'lab',
        'imaging', 'serum', 'blood', 'urine', 'stool', 'and', 'the', 'for',
        'with', 'per', 'all', 'based', 'exact', 'specs', 'specifications',
        'clinical', 'result', 'results',
    ];

    /**
     * Match a service to the best shared V1ResultTemplate by name, description, and heading.
     *
     * Accepts any iterable/collection of objects or models having:
     * id, name, description, content, template_type, is_active.
     */
    public function findBestMatch(
        string $serviceName,
        ?int $categoryId,
        ?string $serviceHtml,
        iterable $templates,
        int $minScore = 40
    ): ?object {
        $collection = $templates instanceof Collection ? $templates : collect($templates);

        $allowedTypes = match ($categoryId) {
            2 => ['lab', 'both'],
            6 => ['imaging', 'both'],
            default => ['lab', 'imaging', 'both'],
        };

        $serviceNorm = mb_strtolower(trim($serviceName));
        $serviceTokens = $this->extractTokens($serviceName);
        $serviceHeading = mb_strtolower($this->extractHeadingText($serviceHtml));
        $serviceHeadingTokens = $this->extractTokens($serviceHeading);

        $bestMatch = null;
        $bestScore = 0;

        foreach ($collection as $tpl) {
            if (!($tpl->is_active ?? true)) {
                continue;
            }
            if (!in_array($tpl->template_type ?? 'lab', $allowedTypes, true)) {
                continue;
            }

            $tplFull = mb_strtolower(trim((string) $tpl->name));
            $tplShort = mb_strtolower(trim((string) preg_replace('/^[^-]+-\s*/', '', (string) $tpl->name)));
            $tplNameTokens = $this->extractTokens((string) $tpl->name);
            $tplDescTokens = $this->extractTokens((string) ($tpl->description ?? ''));
            $tplHeading = mb_strtolower($this->extractHeadingText((string) ($tpl->content ?? '')));
            $tplHeadingTokens = $this->extractTokens($tplHeading);

            $score = 0;
            if ($serviceNorm !== '' && ($serviceNorm === $tplFull || $serviceNorm === $tplShort)) {
                $score += 1000;
            }
            if ($serviceHeading !== '' && $tplHeading !== '' && $serviceHeading === $tplHeading) {
                $score += 500;
            }
            if ($serviceNorm !== '' && $tplShort !== '' && (str_contains($tplShort, $serviceNorm) || str_contains($serviceNorm, $tplShort))) {
                $score += 150;
            }

            $score += count(array_intersect($serviceTokens, $tplNameTokens)) * 40;
            $score += count(array_intersect($serviceTokens, $tplDescTokens)) * 18;
            $score += count(array_intersect($serviceTokens, $tplHeadingTokens)) * 20;

            if ($serviceHeading !== '' && $tplHeading !== '') {
                $score += count(array_intersect($serviceHeadingTokens, $tplHeadingTokens)) * 25;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $tpl;
            }
        }

        return $bestScore >= $minScore ? $bestMatch : null;
    }

    /**
     * Extract normalized alphanumeric tokens excluding boilerplate clinical words.
     *
     * @return array<int, string>
     */
    protected function extractTokens(string $text): array
    {
        $parts = preg_split('/[^a-z0-9]+/', mb_strtolower($text)) ?: [];

        return array_values(array_unique(array_filter(
            $parts,
            fn (string $word): bool => strlen($word) >= 2 && !in_array($word, self::STOP_WORDS, true)
        )));
    }

    /**
     * Extract first visible heading or table header line from HTML content.
     */
    protected function extractHeadingText(?string $html): string
    {
        if (!$html) {
            return '';
        }

        $clean = preg_replace('/<p>\s*(?:&nbsp;|\x{00a0}|\s)*<\/p>/iu', '', $html) ?? $html;
        if (preg_match('/<(?:th|h[1-4]|p)[^>]*>(.*?)<\/(?:th|h[1-4]|p)>/is', $clean, $matches)) {
            return trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES, 'UTF-8'));
        }

        return '';
    }
}
