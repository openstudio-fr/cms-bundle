<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenStudio\CmsBundle\Generation;

/**
 * The mark of a generated content (AI Act, article 50(2)) read back from a file or a column and written again in the
 * shape the generator of the shop gives it (`ai_generated`, `usage`, `model`, `generated_at` as an ATOM date, `log_id`),
 * so that an import cannot plant an attribute of its own on a public page. The shape is the one `StoredProvenanceMarks`
 * reads; writing a mark stays with the host that has a generator.
 */
final class ProvenanceNormalizer
{
    private const string USAGE_PATTERN = '/^[a-z][a-z0-9_]{0,54}\.[a-z][a-z0-9_]{0,71}$/';

    /**
     * NULL for anything that is not a valid mark.
     */
    public static function normalize(mixed $stored): ?string
    {
        if (\is_string($stored)) {
            $stored = json_decode($stored, true);
        } elseif (!\is_array($stored)) {
            return null;
        }

        if (!\is_array($stored) || true !== ($stored['ai_generated'] ?? null)) {
            return null;
        }

        $usage = $stored['usage'] ?? null;
        $model = $stored['model'] ?? null;
        $generatedAt = $stored['generated_at'] ?? null;
        $logId = $stored['log_id'] ?? null;

        if (!\is_string($usage) || 1 !== preg_match(self::USAGE_PATTERN, $usage) || !\is_string($model) || '' === trim($model) || !\is_string($generatedAt) || !\is_int($logId) || $logId < 1) {
            return null;
        }

        try {
            $at = new \DateTimeImmutable($generatedAt);
        } catch (\DateMalformedStringException) {
            return null;
        }

        return json_encode([
            'ai_generated' => true,
            'usage' => $usage,
            'model' => $model,
            'generated_at' => $at->format(\DATE_ATOM),
            'log_id' => $logId,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
