<?php
declare(strict_types=1);

/**
 * JEDYNY szew I/O warstwy pozyskiwania evidence PDF-FIRST. Wszystko, co dotyka sieci,
 * Shopera, dysku i ekstrakcji tekstu (pdftotext), żyje ZA tym interfejsem — dzięki temu
 * PdfEvidenceAcquirer i IdentityBatchRunner pozostają czyste, deterministyczne i testowalne
 * bez sieci (fake source we wstrzyknięciu).
 *
 * Kontrakt: dla produktu zwróć 0..n DOKUMENTÓW już pobranych i z wyekstrahowanym tekstem,
 * każdy z pełnym provenance. Implementacja produkcyjna: ShoperAttachmentPdfSource (załączniki produktu
 * w Shoperze, I/O przez PdfHttpFetcher + PdftotextExtractor; redirecty: 0 — ostrzej niż limit niżej).
 * Każda implementacja MUSI spełnić poniższe wymagania (security review przed pierwszym użyciem):
 *
 *   DISCOVERY  tylko pliki PRZYPISANE do tego produktu w źródle (załączniki produktu w Shoperze);
 *              bez wyszukiwania po nazwie, bez zgadywania URL; web fallback = OSOBNA implementacja
 *              tego interfejsu, uruchamiana dopiero gdy ścieżka PDF nie rozstrzyga (docs/00 TARGET).
 *   SCHEMAT    wyłącznie https; bez file:, ftp:, data:, gopher: itd.
 *   HOST       allowlista hostów (sklep dostawcy, domeny producentów z rejestru) — fail-closed:
 *              host spoza listy = dokument pominięty, nie pobrany.
 *   SSRF       przed połączeniem rozwiązać nazwę i odrzucić adresy prywatne / loopback / link-local /
 *              metadata (RFC1918, 127/8, 169.254/16, ::1, fc00::/7); ponowna kontrola po KAŻDYM redirect.
 *   REDIRECT   limit skoków (np. 3), każdy skok przez tę samą kontrolę schematu/hosta/IP; final_url
 *              = adres, z którego faktycznie pobrano bajty.
 *   LIMITY     timeout połączenia i całkowity, limit rozmiaru odpowiedzi (przerwanie pobierania,
 *              nie tylko kontrola Content-Length), limit liczby dokumentów per produkt.
 *   TYP        akceptować wyłącznie treść wyglądającą na PDF (%PDF- magic), nie polegać na rozszerzeniu
 *              ani Content-Type.
 *   HASH       document_hash = sha256 (lowercase hex, 64 znaki) POBRANYCH BAJTÓW, liczony przed ekstrakcją.
 *   EKSTRAKCJA pdftotext w trybie bez sieci i bez wykonywania skryptów, z timeoutem i limitem
 *              długości tekstu; wynik musi być poprawnym UTF-8 (inaczej PdfTextNormalizer odmawia —
 *              per produkt ERROR w batchu, nie fałszywy wynik); extraction_method ustawia źródło.
 *   BRAK ZAPISU implementacja nie pisze do bazy ani do Shopera; jedynie czyta i zwraca.
 *
 * Kolejność zwracanych dokumentów MUSI być deterministyczna (np. po source_url), bo wynik batcha
 * ma być deterministyczny. Duplikaty (ten sam source_type + hash|url) acquirer pomija — pierwszy wygrywa.
 */
interface PdfEvidenceSource
{
    /**
     * @param array<string, mixed> $product wiersz produktu (co najmniej: id, shoper_product_id)
     * @return array<int, array{source_type: string, source_url: ?string, final_url?: ?string,
     *                          document_hash: ?string, is_official_source: ?int,
     *                          extraction_method?: string, text: string}>
     *         source_type z enum schematu evidence (np. supplier_attachment, manufacturer_datasheet);
     *         source_url albo document_hash WYMAGANE (dedup_key publishera); text = '' gdy ekstrakcja
     *         nie dała tekstu (acquirer zapisze UNAVAILABLE, nie NOT_FOUND).
     */
    public function documentsFor(array $product): array;
}
