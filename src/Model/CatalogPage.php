<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** S4: one page of the catalog, plus the S3 warning count of the whole catalog. */
final class CatalogPage
{
    /** @param Page<Medication> $page */
    public function __construct(public readonly Page $page, public readonly int $warningCount)
    {
    }
}
