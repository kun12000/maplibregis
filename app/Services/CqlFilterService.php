<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Database\Query\Builder;

class CqlFilterService
{
    /**
     * Helper: Mendapatkan nama kolom fisik yang benar (case-insensitive)
     */
    public function getActualColumnName(string $col, array $allowedDbColumns): ?string
    {
        $normalized = $this->normalizeColumnToken($col);
        foreach ($allowedDbColumns as $dbCol) {
            if (strtolower((string) $dbCol) === strtolower($normalized)) {
                return $dbCol;
            }
        }
        return null;
    }

    private function normalizeColumnToken(string $col): string
    {
        $col = trim($col);
        if (strlen($col) >= 2) {
            $first = $col[0];
            $last = $col[strlen($col) - 1];
            if (($first === '"' && $last === '"') || ($first === '`' && $last === '`')) {
                $col = substr($col, 1, -1);
            }
        }
        return str_replace('""', '"', $col);
    }

    private function quoteIdentifier(string $col): string
    {
        return '"' . str_replace('"', '""', $col) . '"';
    }

    private function splitParts(string $cql): array
    {
        $parts = preg_split('/\s+AND\s+(?=(?:[^\']*\'[^\']*\')*[^\']*$)/i', $cql) ?: [];
        return array_values(array_filter(array_map('trim', $parts), fn($p) => $p !== ''));
    }

    private function isImageColumn(string $col): bool
    {
        return in_array(strtolower($col), ['image', 'foto', 'gambar'], true);
    }

    private function matchColumnPrefix(string $part, array $allowedDbColumns): ?array
    {
        $candidates = [];
        foreach ($allowedDbColumns as $dbCol) {
            $candidates[] = (string) $dbCol;
        }
        usort($candidates, fn($a, $b) => strlen($b) <=> strlen($a));

        foreach ($candidates as $dbCol) {
            $quoted = $this->quoteIdentifier($dbCol);
            foreach ([$quoted, $dbCol] as $candidate) {
                if ($candidate === '') continue;
                if (strncasecmp($part, $candidate, strlen($candidate)) === 0) {
                    $rest = substr($part, strlen($candidate));
                    if ($rest === '' || preg_match('/^\s/', $rest) === 1) {
                        return [$dbCol, ltrim($rest)];
                    }
                }
            }
        }

        return null;
    }

    private function parseWrappedNullOrEmpty(string $part, array $allowedDbColumns): ?string
    {
        if (!preg_match('/^\((.+)\)$/s', trim($part), $m)) {
            return null;
        }
        $inner = trim($m[1]);
        $match = $this->matchColumnPrefix($inner, $allowedDbColumns);
        if (!$match) return null;
        [$actualCol, $rest] = $match;

        $pattern = '/^IS\s+NULL\s+OR\s+(.+?)\s*=\s*\'\'$/is';
        if (!preg_match($pattern, $rest, $m2)) {
            return null;
        }
        $rightCol = $this->getActualColumnName(trim($m2[1]), $allowedDbColumns);
        if (!$rightCol || strcasecmp($rightCol, $actualCol) !== 0) {
            return null;
        }
        return $actualCol;
    }

    private function parseWrappedNullOrNotHttp(string $part, array $allowedDbColumns): ?string
    {
        if (!preg_match('/^\((.+)\)$/s', trim($part), $m)) {
            return null;
        }
        $inner = trim($m[1]);
        $match = $this->matchColumnPrefix($inner, $allowedDbColumns);
        if (!$match) return null;
        [$actualCol, $rest] = $match;

        $pattern = "/^IS\\s+NULL\\s+OR\\s+(.+?)\\s+NOT\\s+LIKE\\s+'http%'$/is";
        if (!preg_match($pattern, $rest, $m2)) {
            return null;
        }
        $rightCol = $this->getActualColumnName(trim($m2[1]), $allowedDbColumns);
        if (!$rightCol || strcasecmp($rightCol, $actualCol) !== 0) {
            return null;
        }
        return $actualCol;
    }

    private function parseNotNullAndNotEmpty(string $part, array $allowedDbColumns): ?string
    {
        $match = $this->matchColumnPrefix($part, $allowedDbColumns);
        if (!$match) return null;
        [$actualCol, $rest] = $match;

        $pattern = "/^IS\\s+NOT\\s+NULL\\s+AND\\s+(.+?)\\s*<>\\s*''$/is";
        if (!preg_match($pattern, $rest, $m)) {
            return null;
        }
        $rightCol = $this->getActualColumnName(trim($m[1]), $allowedDbColumns);
        if (!$rightCol || strcasecmp($rightCol, $actualCol) !== 0) {
            return null;
        }
        return $actualCol;
    }

    /**
     * Menerapkan CQL ke Query Builder.
     */
    public function applyToQuery(Builder $query, string $cql, array $allowedDbColumns): void
    {
        if (trim($cql) === '') return;

        foreach ($this->splitParts($cql) as $part) {
            $col = $this->parseWrappedNullOrEmpty($part, $allowedDbColumns);
            if ($col) {
                $qcol = $this->quoteIdentifier($col);
                $query->whereRaw("({$qcol} IS NULL OR {$qcol}::text = '')");
                continue;
            }

            $col = $this->parseWrappedNullOrNotHttp($part, $allowedDbColumns);
            if ($col) {
                $qcol = $this->quoteIdentifier($col);
                $query->whereRaw("({$qcol} IS NULL OR {$qcol}::text NOT LIKE 'http%')");
                continue;
            }

            $col = $this->parseNotNullAndNotEmpty($part, $allowedDbColumns);
            if ($col) {
                $qcol = $this->quoteIdentifier($col);
                $query->whereRaw("({$qcol} IS NOT NULL AND {$qcol}::text <> '')");
                continue;
            }

            $match = $this->matchColumnPrefix($part, $allowedDbColumns);
            if (!$match) {
                Log::debug("CQL filter: ekspresi tidak dikenali, dilewati: [{$part}]");
                continue;
            }
            [$actualCol, $rest] = $match;
            $qcol = $this->quoteIdentifier($actualCol);

            if (preg_match("/^LIKE\\s+'http%'$/i", $rest)) {
                $query->whereRaw("{$qcol}::text LIKE 'http%'");
                continue;
            }

            if (preg_match('/^IS\s+NOT\s+NULL$/i', $rest)) {
                $query->whereNotNull($actualCol)->where($actualCol, '<>', '');
                continue;
            }

            if (preg_match('/^IS\s+NULL$/i', $rest)) {
                $query->where(function ($q) use ($actualCol) {
                    $q->whereNull($actualCol)->orWhere($actualCol, '=', '');
                });
                continue;
            }

            if (preg_match("/^(ILIKE|LIKE)\\s+('(?:[^']|'')*')$/i", $rest, $m)) {
                $val = substr($m[2], 1, -1);
                $val = str_replace("''", "'", $val);
                $query->whereRaw("{$qcol}::text ILIKE ?", [$val]);
                continue;
            }

            if (preg_match("/^(!=|<>|>=|<=|>|<|=)\\s*(.+)$/", $rest, $m)) {
                $operator = $m[1] === '!=' ? '<>' : $m[1];
                $rawVal = trim($m[2]);

                if (preg_match("/^'(.*)'$/s", $rawVal, $vm)) {
                    $val = str_replace("''", "'", $vm[1]);
                } elseif (is_numeric($rawVal)) {
                    $val = $rawVal + 0;
                } else {
                    $val = $rawVal;
                }

                $query->where($actualCol, $operator, $val);
                continue;
            }

            Log::debug("CQL filter: ekspresi tidak dikenali, dilewati: [{$part}]");
        }
    }

    /**
     * Menormalisasi string CQL untuk query layer
     */
    public function normalize(string $cqlFilter, array $dbColumns): string
    {
        if (trim($cqlFilter) === '') {
            return '';
        }

        $normalizedParts = [];

        foreach ($this->splitParts($cqlFilter) as $part) {
            $col = $this->parseWrappedNullOrEmpty($part, $dbColumns);
            if ($col) {
                $qcol = $this->quoteIdentifier($col);
                $normalizedParts[] = "({$qcol} IS NULL OR {$qcol} = '')";
                continue;
            }

            $col = $this->parseWrappedNullOrNotHttp($part, $dbColumns);
            if ($col) {
                $qcol = $this->quoteIdentifier($col);
                $normalizedParts[] = "({$qcol} IS NULL OR {$qcol} NOT LIKE 'http%')";
                continue;
            }

            $col = $this->parseNotNullAndNotEmpty($part, $dbColumns);
            if ($col) {
                $qcol = $this->quoteIdentifier($col);
                $normalizedParts[] = "{$qcol} IS NOT NULL AND {$qcol} <> ''";
                continue;
            }

            $match = $this->matchColumnPrefix($part, $dbColumns);
            if (!$match) {
                continue; // drop unknown/unsafe expression
            }
            [$actualCol, $rest] = $match;
            $qcol = $this->quoteIdentifier($actualCol);

            if (preg_match('/^(IS\s+NOT\s+NULL|IS\s+NULL)$/i', $rest, $m)) {
                $op = strtoupper($m[1]);
                if ($op === 'IS NOT NULL') {
                    $normalizedParts[] = $this->isImageColumn($actualCol)
                        ? "{$qcol} LIKE 'http%'"
                        : "{$qcol} IS NOT NULL AND {$qcol} <> ''";
                } else {
                    $normalizedParts[] = $this->isImageColumn($actualCol)
                        ? "({$qcol} IS NULL OR {$qcol} NOT LIKE 'http%')"
                        : "({$qcol} IS NULL OR {$qcol} = '')";
                }
                continue;
            }

            if (preg_match("/^LIKE\\s+'http%'$/i", $rest)) {
                $normalizedParts[] = "{$qcol} LIKE 'http%'";
                continue;
            }

            if (preg_match("/^(ILIKE|LIKE)\\s+('(?:[^']|'')*')$/i", $rest, $m)) {
                $normalizedParts[] = $qcol . ' ' . strtoupper($m[1]) . ' ' . $m[2];
                continue;
            }

            if (preg_match("/^(!=|<>|>=|<=|>|<|=)\\s*(.+)$/", $rest, $m)) {
                $operator = $m[1];
                $rawVal = trim($m[2]);
                $normalizedParts[] = $qcol . ' ' . $operator . ' ' . $rawVal;
                continue;
            }

            // Unknown operator/expression for a known column: skip for safety.
        }

        return implode(' AND ', $normalizedParts);
    }
}
