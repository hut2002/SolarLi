<?php
declare(strict_types=1);

/**
 * Błąd danych adaptera dostawcy (brak wymaganego pola tożsamości itp.).
 *
 * Frozen design v1 §5.2 / plan v1 §5 FINGERPRINT: "brak pól -> ADAPTER_ERROR;
 * nigdy zgadywanie brakujących pól". Warstwa runu mapuje go na FAILED
 * fail_reason=ADAPTER_ERROR (bez dzieci, NOTE-3) — poza zakresem G1.
 */
final class IdentityAdapterException extends \RuntimeException
{
}
