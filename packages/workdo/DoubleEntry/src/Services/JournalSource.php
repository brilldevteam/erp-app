<?php

namespace Workdo\DoubleEntry\Services;

/**
 * Where a journal came from: typed by hand, made by the system, or imported from Zoho.
 * Imported journals are saved as manual entries with a "Zoho ..." reference, so the reference decides.
 */
class JournalSource
{
    public const TYPES = ['manual', 'automatic', 'imported'];

    /** Longest name first: "Zoho Credit Note Refund" must not be read as "Zoho Credit Note". */
    private const IMPORTED_SOURCES = [
        'Zoho Credit Note Refund', 'Zoho Credit Note', 'Zoho Customer Payment', 'Zoho Vendor Payment', 'Zoho Vendor Credit',
        'Zoho Expense Refund', 'Zoho Expense', 'Zoho Invoice', 'Zoho Bill', 'Zoho Journal', 'Zoho Transfer Fund', 'Zoho Owner Contribution',
    ];

    public static function type(?string $entryType, ?string $referenceType): string
    {
        if (stripos((string) $referenceType, 'zoho') === 0) {
            return 'imported';
        }

        return $entryType === 'manual' ? 'manual' : 'automatic';
    }

    /** A short source name without the document number, so it can be used as a filter. */
    public static function source(?string $entryType, ?string $referenceType): string
    {
        $reference = trim((string) $referenceType);
        $type = self::type($entryType, $reference);

        if ($type === 'imported') {
            foreach (self::IMPORTED_SOURCES as $source) {
                if (stripos($reference, $source) === 0) {
                    return $source;
                }
            }

            return $reference;
        }
        if ($type === 'manual') {
            return stripos($reference, 'reversal') !== false ? 'Manual Journal Reversal' : 'Manual Journal';
        }

        return $reference === '' ? 'Automatic' : ucwords(str_replace('_', ' ', $reference));
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'manual' => __('Manual'),
            'imported' => __('Imported'),
            default => __('Automatic'),
        };
    }
}
