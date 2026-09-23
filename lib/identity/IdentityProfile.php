<?php
declare(strict_types=1);

require_once __DIR__ . '/evidence/PdfEvidenceSource.php';

/**
 * GRANICA rdzeń tożsamości <-> dostawca / domena. Generyczny workflow (IdentityProductProcessor, selektor NEW,
 * IdentityMpnRunner, kolejka operatora, publisher, decision writer) zna WYŁĄCZNIE ten interfejs. Cała wiedza
 * specyficzna — ścieżki raw_json dostawcy, etykiety dystrybutorów, prefiksy linii, słowniki marek, heurystyki nazw,
 * zakres kategorii, rejestr producentów i źródła dokumentów — żyje w implementacji (lib/identity/adapter/).
 * Nowy dostawca / nowa branża = nowa implementacja tego interfejsu (+ jej konfiguracja), bez zmian schematu DB,
 * runnera, kolejki i decyzji.
 *
 * Kontrakt: implementacja NIE pisze do bazy ani do API; sieć tylko przez źródła evidence (GET, allowlista).
 */
interface IdentityProfile
{
    /** Stały identyfikator profilu (CLI --profile, meta przebiegu). */
    public function profileId(): string;

    /**
     * Zakres produktów objętych profilem: wartości products.allegro_category_id. Niepusta lista stringów.
     *
     * @return array<int, string>
     */
    public function scopeCategoryIds(): array;

    /**
     * Adapter: wiersz products -> wejście tożsamości.
     *
     * @param array<string, mixed> $productRow
     * @return array{supplier_id: string, source_product_ref: string, product_id: int, availability: string,
     *               identity_fields: array<string, mixed>}
     */
    public function identityInput(array $productRow): array;

    /**
     * Przygotowanie przebiegu dla WYBRANYCH produktów (np. listing załączników u dostawcy). Niepełny listing =
     * IdentitySourceHaltedException (błąd przejściowy: przebieg nie publikuje niczego, produkty zostają NEW).
     *
     * @param array<int, array<string, mixed>> $productRows
     */
    public function prepare(array $productRows): void;

    /**
     * Plan jednego produktu — BEZ sieci.
     *
     * @param array<string, mixed> $productRow
     * @param array<string, mixed> $identityInput wynik identityInput()
     * @return array{candidates: array<int, array<string, mixed>>, search_candidates: array<int, array<string, mixed>>,
     *               search: bool, source_product: array<string, mixed>, facts: array<string, mixed>}
     *   candidates        WSZYSCY kandydaci do zapisu (odrzuceni z rejection_reason; kontrakt publishera),
     *   search_candidates podzbiór dopasowywany w dokumentach (evidence wiąże się wyłącznie z nimi),
     *   search            czy w ogóle szukać evidence (np. zestaw: nie),
     *   source_product    wiersz produktu dla źródeł evidence (np. + manufacturer_key),
     *   facts             wejście classify().
     */
    public function plan(array $productRow, array $identityInput): array;

    /**
     * Źródła evidence w KOLEJNOŚCI (PDF dostawcy najpierw, fallback dalej). Pierwsze źródło, którego evidence daje
     * dokładnie jeden klucz FOUND/FOR, rozstrzyga; kolejnych się nie odpytuje.
     *
     * @return array<int, PdfEvidenceSource>
     */
    public function evidenceSources(): array;

    /**
     * Klasa kolejki (IdentityQueueClass::CLASSES) + sugerowana akcja (albo null = domyślna dla klasy).
     *
     * @param array<string, mixed> $facts    z plan()
     * @param array{candidate_key: string, code: string, source_type: string, is_official_source: ?int}|null $resolved
     *        evidence rozstrzygające (jedyny klucz FOUND/FOR/MATCH_EXACT) albo null
     * @return array{class: string, action: ?string}
     */
    public function classify(array $facts, ?array $resolved): array;

    /**
     * Źródła / hosty zatrzymane w tym przebiegu (raport; bez sekretów).
     *
     * @return array<string, string>
     */
    public function haltedSources(): array;
}
