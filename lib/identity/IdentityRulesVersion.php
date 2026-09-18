<?php
declare(strict_types=1);

/**
 * Wersja reguł pipeline'u tożsamości (frozen design v1 §5.4, plan v1 S3).
 *
 * rules_version = 'cand-vN|dec-vN|brand-vN|pdfnorm-vN|host-vN'. Zmiana DOWOLNEGO
 * członu -> triage REVERIFY 'rules' (predykat 3(a)) i supersede decyzji ACTIVE
 * (v4.1 3.5). Reguły są kodem, nie danymi w DB.
 *
 * Wartości startowe: cand-v2 / dec-v2 = wersje reguł, którymi wykonano
 * VALIDATION 282 (raport 20260911-080123, harness cand-v2/dec-v2); brand-v1 = v1 §5.4;
 * host-v2 = pełny PSL (v4 §7.3); pdfnorm-v1 = pierwsza wersja normalizacji komórek
 * (v1 §7.2 nie numeruje — etykieta własna kodu). Etykiety identyfikują TEN kod,
 * nie harness Pythona; przed M2 (backfill głów) zmiana etykiety jest bezkosztowa.
 */
final class IdentityRulesVersion
{
    public const CANDIDATE_RULES = 'cand-v2';
    public const DECISION_RULES = 'dec-v2';
    public const BRAND_RULES = 'brand-v1';
    public const PDFNORM_RULES = 'pdfnorm-v1';
    public const HOST_RULES = 'host-v2';

    public static function current(): string
    {
        return implode('|', [
            self::CANDIDATE_RULES,
            self::DECISION_RULES,
            self::BRAND_RULES,
            self::PDFNORM_RULES,
            self::HOST_RULES,
        ]);
    }

    /** generator_version zapisywany na kandydacie (v3 4.3) = człon reguł kandydatów. */
    public static function generatorVersion(): string
    {
        return self::CANDIDATE_RULES;
    }

    /** trust_rule_version zapisywany na evidence (v3 §7, v4 §7.3) = człon reguł hosta. */
    public static function trustRuleVersion(): string
    {
        return self::HOST_RULES;
    }
}
