<?php
declare(strict_types=1);

/**
 * Naruszenie niezmiennika warstwy tożsamości (frozen design v4.2/v4.2.1/v4.2.2).
 *
 * Rzucany przez czyste funkcje modułu, gdy wejście łamie niezmiennik, którego
 * kod NIE wolno "naprawić" po cichu (np. dwie decyzje CODE ACTIVE, recompute bez E,
 * ACCEPTED bez accepted_code). Warstwa publikacji mapuje go na FAILED
 * fail_reason=INVARIANT_VIOLATION (plan v1 NOTE-4) — poza zakresem G1.
 */
final class IdentityInvariantException extends \RuntimeException
{
}
