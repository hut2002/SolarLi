<?php
declare(strict_types=1);

require_once __DIR__ . '/../IdentityStateReader.php';
require_once __DIR__ . '/../IdentityAdapterException.php';
require_once __DIR__ . '/../IdentityInvariantException.php';

/**
 * Produkcyjna implementacja IdentityStateReader na PDO (plan v1 S5 „lib/identity/repo/";
 * interfejs: lib/identity/IdentityStateReader.php).
 *
 * LOKALIZACJA: lib/identity/repo/ (NIE lib/identity/*.php) — plan v1 rozdziela moduł CZYSTY
 * (S3, lib/identity/*.php: zero DB/sieci, egzekwowane T-N10/T-N39 w identity_unit_test.php)
 * od warstwy PERSISTENCE (S5, lib/identity/repo/), która jako jedyna dotyka PDO.
 *
 * ZAKRES (S5, warstwa odczytu):
 *   Wyłącznie SELECT-y potrzebne predykatom / recompute / triage — te same 7 metod, które
 *   spełnia testowa InMemoryIdentityState (tests/support). SqlIdentityState i InMemoryIdentityState
 *   są WYMIENNE: ta sama semantyka scope (identity_id / evaluation_id), ten sam porządek
 *   (ORDER BY id — I14, „porządek po id, nie po czasie"), te same null/[] przy braku wiersza.
 *
 * POZA ZAKRESEM (S6, FROZEN — NIE tutaj):
 *   odczyt/lock GŁOWY product_identity (FOR UPDATE), bootstrapHead/H0, publikacja DONE/FAILED,
 *   sekwencje decyzji (REPLACED/REVOKED/supersede), mutacje candidates.status, projekcja, RunLock.
 *   Głowę czyta i blokuje warstwa runu (S6) i przekazuje ją do triage/predykatów jako argument
 *   (IdentityTriage::decide($head, …), IdentityDecisionRules::refuse*($head, …),
 *   IdentityPredicates::sharedDocHash($head, …)) — reader NIGDY nie czyta głowy.
 *
 * DECYZJE O STANIE: żadnych. Ta klasa nie liczy żadnego predykatu ani statusu — to robi
 * IdentityPredicates / IdentityRecomputeHead / IdentityTriage. Zero duplikacji frozen predicates.
 *
 * MAPOWANIE TYPÓW: wiersze = FETCH_ASSOC (klucze = nazwy kolumn planu v1 §3.3). Wartości oddawane
 * tak, jak zwraca sterownik (skalary/NULL); kolumny JSON pozostają STRINGIEM — warstwa domenowa
 * dekoduje sama (IdentityRecomputeHead::snapshot / normalizeForCompare: „baza oddaje string").
 * Reader nie dekoduje JSON, nie rzutuje id — konsumenci rzutują (int)/(string) u siebie.
 *
 * FAIL-CLOSED: brak wiersza => null / [] (prawdziwie, bez fabrykowania). Błąd zapytania
 * (brak tabeli, utrata połączenia, PDO nie w trybie wyjątków) => IdentityAdapterException,
 * NIGDY ciche [] — „brak danych" musi być odróżnialny od „zapytanie padło" (inaczej pipeline
 * ruszyłby na fałszywej pustce). Duplikat wiersza po kluczu jednoznacznym (id / (id,identity)) =>
 * IdentityInvariantException (niespójność schematu, której UNIQUE plan v1 §3.3 zabrania).
 *
 * WSPÓŁDZIELENIE POŁĄCZENIA (przygotowanie pod S6): PDO jest WSTRZYKIWANE (konstruktor), nie
 * tworzone tutaj. S6 skonstruuje pisarza z TEGO SAMEGO uchwytu PDO/transakcji, więc odczyty
 * (ten reader) i atomiczne zapisy (S6) dzielą jedną transakcję. Produkcyjnie: new SqlIdentityState($db->pdo()).
 */
final class SqlIdentityState implements IdentityStateReader
{
    /** Nazwy tabel — plan v1 §3.3 (A4-A7). Jedno źródło; S6 (pisarz) użyje tych samych stałych. */
    public const T_EVALUATIONS = 'product_identity_evaluations';
    public const T_CANDIDATES  = 'product_identity_candidates';
    public const T_EVIDENCE    = 'product_identity_evidence';
    public const T_DECISIONS   = 'product_identity_decisions';

    private \PDO $pdo;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** {@inheritDoc} decisions tej identity, ORDER BY id ASC (I14). */
    public function decisionsFor(int $identityId): array
    {
        return $this->fetchAll(
            'SELECT * FROM ' . self::T_DECISIONS . ' WHERE identity_id = ? ORDER BY id ASC',
            [$identityId]
        );
    }

    /** {@inheritDoc} ostatnia ocena run_state='DONE' (max id) albo null. */
    public function lastDoneEvaluation(int $identityId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM ' . self::T_EVALUATIONS
                . " WHERE identity_id = ? AND run_state = 'DONE' ORDER BY id DESC LIMIT 1",
            [$identityId],
            false // ORDER BY … LIMIT 1: z definicji ≤ 1 wiersz, brak guardu duplikatu
        );
    }

    /** {@inheritDoc} */
    public function evaluationById(int $evaluationId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM ' . self::T_EVALUATIONS . ' WHERE id = ? LIMIT 2',
            [$evaluationId],
            true
        );
    }

    /** {@inheritDoc} kandydaci oceny, ORDER BY id ASC (I14). */
    public function candidatesOf(int $evaluationId): array
    {
        return $this->fetchAll(
            'SELECT * FROM ' . self::T_CANDIDATES . ' WHERE evaluation_id = ? ORDER BY id ASC',
            [$evaluationId]
        );
    }

    /** {@inheritDoc} evidence oceny (CHECK i MATCH), ORDER BY id ASC (I14). */
    public function evidenceOf(int $evaluationId): array
    {
        return $this->fetchAll(
            'SELECT * FROM ' . self::T_EVIDENCE . ' WHERE evaluation_id = ? ORDER BY id ASC',
            [$evaluationId]
        );
    }

    /** {@inheritDoc} */
    public function evidenceById(int $evidenceId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM ' . self::T_EVIDENCE . ' WHERE id = ? LIMIT 2',
            [$evidenceId],
            true
        );
    }

    /**
     * {@inheritDoc}
     * SHARED_DOC e2 (v4.1 3.5): EXISTS evidence e2 z tym samym document_hash, INNEJ identity,
     * result='FOUND', candidate_id IS NULL (discovery, nie MATCH) i evaluation_id > :after
     * (porządek po id ocen, nie po czasie — I14).
     */
    public function hasForeignDiscoveryAfter(string $documentHash, int $identityId, int $afterEvaluationId): bool
    {
        $stmt = $this->run(
            'SELECT 1 FROM ' . self::T_EVIDENCE
                . " WHERE document_hash = ? AND identity_id <> ? AND result = 'FOUND'"
                . ' AND candidate_id IS NULL AND evaluation_id > ? LIMIT 1',
            [$documentHash, $identityId, $afterEvaluationId]
        );

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<int, scalar> $params
     * @return array<int, array<string, mixed>>
     */
    private function fetchAll(string $sql, array $params): array
    {
        $rows = $this->run($sql, $params)->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === false) {
            throw new IdentityAdapterException('SqlIdentityState: fetchAll zwrócił false — ' . $sql);
        }

        /** @var array<int, array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * @param array<int, scalar> $params
     * @param bool               $guardDuplicate true => rzuć, gdy zapytanie po kluczu jednoznacznym
     *                                            zwróci > 1 wiersz (niespójność UNIQUE, plan v1 §3.3)
     * @return array<string, mixed>|null
     */
    private function fetchOne(string $sql, array $params, bool $guardDuplicate): ?array
    {
        $rows = $this->run($sql, $params)->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === false) {
            throw new IdentityAdapterException('SqlIdentityState: fetchOne zwrócił false — ' . $sql);
        }
        if ($rows === []) {
            return null;
        }
        if ($guardDuplicate && count($rows) > 1) {
            throw new IdentityInvariantException('SqlIdentityState: > 1 wiersz po kluczu jednoznacznym (UNIQUE naruszony) — ' . $sql);
        }

        /** @var array<string, mixed> $first */
        $first = $rows[0];

        return $first;
    }

    /**
     * Przygotuj + wykonaj. Fail-closed niezależnie od trybu błędów wstrzykniętego PDO:
     * prepare()/execute() zwracające false => wyjątek (nie ciche []).
     *
     * @param array<int, scalar> $params
     */
    private function run(string $sql, array $params): \PDOStatement
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            if ($stmt === false) {
                throw new IdentityAdapterException('SqlIdentityState: prepare() nieudany — ' . $sql);
            }
            if ($stmt->execute($params) === false) {
                throw new IdentityAdapterException('SqlIdentityState: execute() nieudany — ' . $sql);
            }
        } catch (\PDOException $e) {
            throw new IdentityAdapterException('SqlIdentityState: błąd PDO — ' . $sql . ' — ' . $e->getMessage(), 0, $e);
        }

        return $stmt;
    }
}
