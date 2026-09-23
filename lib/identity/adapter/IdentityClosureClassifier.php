<?php
declare(strict_types=1);

require_once __DIR__ . '/../IdentityQueueClass.php';

/**
 * WARSTWA ADAPTERA (domena PV): słowa osprzętu PV, urządzenia (panel/falownik/magazyn) — heurystyka profilu
 * JelonekPvIdentityProfile, nie rdzeń. Klasy i ich mapowanie na pola oceny: rdzeń IdentityQueueClass (generyczny).
 *
 * Klasyfikacja ZAMKNIĘCIA kategorii (np. Allegro 322024): każdy produkt dostaje DOKŁADNIE jedną klasę i jedną
 * sugerowaną akcję operatora. PURE (zero DB / sieci / zegara). To jest kolejka decyzji dla operatora, NIE decyzja:
 * nic tu nie akceptuje MPN, nie nadaje kodów i nie ustawia NO_MPN.
 *
 * KLASY (kolejność reguł = priorytet):
 *   VERIFIED_MANUFACTURER_MPN  pełny kod z nazwy potwierdzony w oficjalnym dokumencie producenta (evidence z
 *                              dry-run producenta `--evidence-out`, OfficialManufacturerPdfSource) — akcja: brak w tej
 *                              kolejce; zapis evidence i decyzja ACCEPT_CANDIDATE operatora nadal pod bramką.
 *   BUSINESS_DECISION_REQUIRED zestaw (IdentityNameGuards::isKit) — DECIDE_BUNDLE.
 *   OPERATOR_SET_CODE          osprzęt z linii dostawcy / dystrybutora (etykieta dystrybutora albo prefiks linii
 *                              montażowej w nazwie) bez kodu katalogowego — SET_OWN_CODE.
 *   NO_MPN_CANDIDATE           osprzęt / materiał bez żadnej marki i bez kodu — CONFIRM_NO_MPN (NIE finalne NO_MPN).
 *   REVIEW                     marka rozpoznana albo kod w nazwie, ale bez potwierdzenia: producent spoza
 *                              zweryfikowanych domen z kodem w nazwie -> VERIFY_MANUFACTURER; pozostałe -> REVIEW_MPN.
 *   UNKNOWN                    brak marki, brak kodu, brak typu osprzętu.
 *
 * Typ osprzętu (COMMODITY_WORDS) wyprowadzony z nazw LIVE 322024 (2026-09-23); to heurystyka kolejki, nie reguła
 * dowodowa. Wiedza o DOSTAWCY (etykiety dystrybutora, prefiksy linii montażowych) przychodzi z zewnątrz jako flagi
 * `distributor_label` / `supplier_line` — moduł nie zna nazw dostawcy (niezmiennik T-N10, review architektury).
 */
final class IdentityClosureClassifier
{
    public const VERIFIED = IdentityQueueClass::VERIFIED;
    public const OPERATOR_SET_CODE = IdentityQueueClass::OPERATOR_SET_CODE;
    public const NO_MPN_CANDIDATE = IdentityQueueClass::NO_MPN_CANDIDATE;
    public const BUSINESS = IdentityQueueClass::BUSINESS;
    public const REVIEW = IdentityQueueClass::REVIEW;
    public const UNKNOWN = IdentityQueueClass::UNKNOWN;
    public const CLASSES = IdentityQueueClass::CLASSES;

    /** Rdzenie słów typu osprzętu / materiału montażowego i instalacyjnego (lowercase, początek słowa). */
    private const COMMODITY_WORDS = [
        'klema', 'klemy', 'mostek', 'profil', 'kątownik', 'ceownik', 'ekierka', 'uchwyt', 'szyn', 'łącznik', 'wspornik',
        'podpora', 'stężenie', 'króciec', 'obejma', 'klips', 'zacisk', 'nasadka', 'taśma', 'uszczel', 'wiatrownica',
        'mocowanie', 'carport', 'stojak', 'trójkąt', 'kształtownik', 'osłona', 'taca', 'filc', 'adapter', 'dwugwint',
        'konstrukcja', 'podstawa', 'stół', 'klucze', 'przewód', 'kabel', 'złącze', 'złączka', 'trójnik', 'rozdzielacz',
        'śruba', 'nakrętka', 'podkładka', 'blacha', 'kotwa',
    ];

    /**
     * @param array{name: string, label: ?string, mfr_class: string, manufacturer_key: ?string, verified_code: ?string,
     *              candidate_codes: array<int, string>, brand_hit: bool, distributor_label: bool, supplier_line: bool} $p
     *        mfr_class = klasa z identity_mfr_classify (BATCH / BUSINESS_DECISION_REQUIRED / NOT_IN_REGISTRY /
     *        NO_MANUFACTURER / NO_OFFICIAL_DOCUMENT); brand_hit = nazwa zawiera nazwę producenta ze słownika dostawcy;
     *        distributor_label = etykieta producenta to dystrybutor / linia montażowa (lista po stronie wywołującego:
     *        moduł nie zna nazw dostawcy, niezmiennik T-N10); supplier_line = nazwa zaczyna się prefiksem linii
     *        montażowej dostawcy (wykrycie po stronie wywołującego).
     * @return array{class: string, action: ?string, reason: string}
     */
    public static function classify(array $p): array
    {
        $name = (string) $p['name'];
        $codes = array_values($p['candidate_codes']);
        $distributorLabel = $p['label'] !== null && $p['distributor_label'];
        $brandLabel = $p['label'] !== null && !$distributorLabel;

        if ($p['verified_code'] !== null && $p['verified_code'] !== '') {
            return ['class' => self::VERIFIED, 'action' => null, 'reason' => 'kod potwierdzony w oficjalnym dokumencie producenta'];
        }
        if ($p['mfr_class'] === 'BUSINESS_DECISION_REQUIRED') {
            return ['class' => self::BUSINESS, 'action' => 'DECIDE_BUNDLE', 'reason' => 'zestaw: kody w nazwie należą do komponentów'];
        }
        $commodity = self::isCommodity($name);
        $supplierLine = $p['supplier_line'];
        if ($commodity && ($distributorLabel || $supplierLine) && !$brandLabel && !$p['brand_hit']) {
            return $codes === []
                ? ['class' => self::OPERATOR_SET_CODE, 'action' => 'SET_OWN_CODE', 'reason' => 'osprzęt z linii dostawcy/dystrybutora bez kodu katalogowego']
                : ['class' => self::REVIEW, 'action' => 'REVIEW_MPN', 'reason' => 'osprzęt z linii dostawcy z kodem katalogowym w nazwie (niezweryfikowany)'];
        }
        if ($commodity && !$brandLabel && !$p['brand_hit'] && $p['manufacturer_key'] === null) {
            return $codes === []
                ? ['class' => self::NO_MPN_CANDIDATE, 'action' => 'CONFIRM_NO_MPN', 'reason' => 'osprzęt/materiał bez marki i bez kodu']
                : ['class' => self::REVIEW, 'action' => 'VERIFY_MANUFACTURER', 'reason' => 'osprzęt bez producenta w danych, z kodem w nazwie'];
        }
        if ($p['manufacturer_key'] !== null) {
            return ['class' => self::REVIEW, 'action' => 'REVIEW_MPN', 'reason' => match (true) {
                $codes === [] => 'producent zweryfikowany, nazwa bez kodu modelu',
                $p['mfr_class'] === 'NO_OFFICIAL_DOCUMENT' => 'producent zweryfikowany, brak oficjalnego dokumentu w rejestrze (kod niesprawdzony)',
                default => 'producent zweryfikowany, kod nie potwierdzony w oficjalnych dokumentach',
            }];
        }
        if ($brandLabel || $p['brand_hit'] || $codes !== []) {
            return $codes !== []
                ? ['class' => self::REVIEW, 'action' => 'VERIFY_MANUFACTURER', 'reason' => 'kod w nazwie; domena producenta niezweryfikowana (< 2 sygnały) albo producent spoza rejestru']
                : ['class' => self::REVIEW, 'action' => 'REVIEW_MPN', 'reason' => 'marka rozpoznana, nazwa bez kodu modelu'];
        }
        if (self::isDevice($name)) {
            return ['class' => self::REVIEW, 'action' => 'VERIFY_MANUFACTURER', 'reason' => 'urządzenie (panel/falownik/magazyn/...) marki spoza słownika dostawcy, bez kodu'];
        }

        return ['class' => self::UNKNOWN, 'action' => 'REVIEW_MPN', 'reason' => 'brak marki, kodu i typu osprzętu w danych'];
    }

    /**
     * Grupa produktu BEZ PRODUCENTA URZĄDZENIA (brak etykiety albo etykieta dystrybutora, brak klucza producenta);
     * null dla produktów z etykietą marki. Analityczny podział kolejki, nie zmienia klasy. Priorytet:
     *   E_KIT                  zestaw
     *   A_BRAND_NO_METADATA    marka w nazwie albo urządzenie (panel/falownik/...) — producent do ustalenia
     *   C_OWN_DISTRIBUTOR      linia montażowa dostawcy albo etykieta dystrybutora
     *   B_GENERIC_ACCESSORY    generyczny osprzęt elektryczny (złącze, rozdzielacz, bezpiecznik...)
     *   D_COMMODITY            element montażowy / profil / śruba / kabel
     *   F_UNCLEAR              reszta
     *
     * @param array{name: string, label: ?string, mfr_class: string, manufacturer_key: ?string, brand_hit: bool, distributor_label: bool,
     *              supplier_line: bool} $p
     */
    public static function noProducerGroup(array $p): ?string
    {
        $distributorLabel = $p['label'] !== null && $p['distributor_label'];
        if (($p['label'] !== null && !$distributorLabel) || $p['manufacturer_key'] !== null) {
            return null;
        }
        $name = (string) $p['name'];
        $commodity = self::isCommodity($name);

        return match (true) {
            $p['mfr_class'] === 'BUSINESS_DECISION_REQUIRED' => 'E_KIT',
            $p['brand_hit'] || (self::isDevice($name) && !$commodity) => 'A_BRAND_NO_METADATA',
            $distributorLabel || $p['supplier_line'] => 'C_OWN_DISTRIBUTOR',
            preg_match('/(?<![\p{L}\p{N}])(złącz|konektor|trójnik|rozdzielacz|bezpiecznik|ogranicznik|rozłącznik|wyłącznik|mc4)/iu', $name) === 1 => 'B_GENERIC_ACCESSORY',
            $commodity => 'D_COMMODITY',
            default => 'F_UNCLEAR',
        };
    }

    public static function isCommodity(string $name): bool
    {
        $n = mb_strtolower($name, 'UTF-8');
        foreach (self::COMMODITY_WORDS as $w) {
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '/u', $n) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Urządzenie (nie osprzęt): panel, falownik, magazyn, akumulator, optymalizator, ładowarka, moduł bateryjny. */
    public static function isDevice(string $name): bool
    {
        return preg_match('/(?<![\p{L}\p{N}])(panel|falownik|magazyn|akumulator|optymalizator|ładowark|moduł bateryjny|inverter)/iu', $name) === 1;
    }
}
