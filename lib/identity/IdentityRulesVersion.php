<?php
declare(strict_types=1);

/**
 * Wersja reguł pipeline'u tożsamości (frozen design v1 §5.4, plan v1 S3).
 *
 * rules_version = 'cand-vN|dec-vN|brand-vN|pdfnorm-vN|host-vN'. Zmiana DOWOLNEGO
 * członu -> triage REVERIFY 'rules' (predykat 3(a)) i supersede decyzji ACTIVE
 * (v4.1 3.5). Reguły są kodem, nie danymi w DB.
 *
 * Wartości startowe (pilot 3478, 2026-09-22): cand-v2|dec-v2|brand-v1|pdfnorm-v1|host-v2.
 * Podbicie przed pierwszym produkcyjnym zapisem (run MPN-PRODUCTION-WORKFLOW-BC, delta zmierzona w kodzie):
 *   cand-v3    strażnicy nazwy (IdentityNameGuards: odwołania kompatybilności, końcówki kodów ze spacją,
 *              modyfikator wariantu) odrzucają kandydatów name_token z rejection_reason — dotąd tylko dry-run;
 *   dec-v3     C1 (906d51c): wiązanie evidence decyzji z kandydatem + allowlista FOUND/MATCH_EXACT/FOR dla ACCEPT;
 *   brand-v1   BEZ ZMIAN: rozpoznanie marki zapisywane w bazie (resolved_manufacturer_*, evidence brand_resolution)
 *              nadal nie istnieje; rejestr producentów służy wyłącznie wyborowi dokumentów (człon host);
 *   pdfnorm-v2 sklejanie komórek tabel (PdfTableCellJoiner) + reguły matchera (MIN_ALNUM, FAMILY_DESIGNATOR, DIMENSION);
 *   host-v3    rejestr zweryfikowanych domen producentów (ManufacturerRegistry, >= 2 typy sygnałów).
 * Głowa 3478 zachowuje starą etykietę: zwykły runner wybiera wyłącznie produkty NEW, więc REVERIFY 'rules'
 * następuje tylko w jawnym trybie maintenance (bramka operatora).
 */
final class IdentityRulesVersion
{
    public const CANDIDATE_RULES = 'cand-v3';
    public const DECISION_RULES = 'dec-v3';
    public const BRAND_RULES = 'brand-v1';
    public const PDFNORM_RULES = 'pdfnorm-v2';
    public const HOST_RULES = 'host-v3';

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
