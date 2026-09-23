<?php
declare(strict_types=1);

/**
 * Źródło evidence zatrzymane w trakcie przebiegu (429 / WAF / 403 / seria błędów). GENERYCZNY sygnał BŁĘDU
 * PRZEJŚCIOWEGO: produkt, dla którego źródło się zatrzymało, NIE może dostać oceny REVIEW/UNKNOWN z niepełnym
 * evidence — zostaje NEW/PENDING i wraca w kolejnym przebiegu (IdentityProductProcessor::OUTCOME_RETRY).
 * Implementacje źródeł rzucają ten typ (albo podklasę), rdzeń nie zna konkretnych źródeł.
 */
class IdentitySourceHaltedException extends RuntimeException
{
}
