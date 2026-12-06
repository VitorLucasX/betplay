<?php

namespace App\Services\Betting;

use Carbon\CarbonImmutable;

final class OfficialFixture
{
    /**
     * Tolerância de AWD/WO com placar inconsistente.
     *
     * A API-Football documenta `fixture.date` como o horário oficial da partida
     * (ISO-8601 com offset). Esse valor chega aqui em `kickoff`. A anulação
     * ocorre quando o instante atual é maior ou igual a esse kickoff mais 72
     * horas. A comparação usa o timestamp absoluto, não o texto nem o fuso
     * da máquina. Kickoff ausente ou sem offset continua em espera.
     */
    public const AWARDED_INCONSISTENT_GRACE_HOURS = 72;

    /**
     * O mercado result usa o placar do tempo regulamentar (`score.fulltime`).
     * Em AET e PEN, `goals` inclui a prorrogação e `score.penalty` é a disputa
     * de pênaltis. Nenhum dos dois decide a seleção.
     *
     * @param  array<string, mixed>  $fixture
     */
    public static function decide(array $fixture): FixtureDecision
    {
        $short = strtoupper(trim((string) ($fixture['short'] ?? '')));
        [$home, $away] = self::pair($fixture, 'regulation');
        [$halftimeHome, $halftimeAway] = self::pair($fixture, 'halftime');
        $updatedAt = self::instant($fixture['updated_at'] ?? null);

        $decision = new FixtureDecision(
            fixtureId: (int) ($fixture['id'] ?? 0),
            short: $short,
            action: 'wait',
            home: $home,
            away: $away,
            halftimeHome: $halftimeHome,
            halftimeAway: $halftimeAway,
            updatedAt: $updatedAt,
        );

        if (in_array($short, ['CANC', 'ABD'], true)) {
            return self::withAction($decision, 'void');
        }

        if (in_array($short, ['FT', 'AET', 'PEN'], true)) {
            if (! self::valid($home, $away)) {
                return $decision;
            }

            if ($short === 'FT' && ! self::goalsAgree($fixture, $home, $away)) {
                return $decision;
            }

            return self::withAction($decision, 'grade');
        }

        if (in_array($short, ['AWD', 'WO'], true)) {
            if (self::awardedScoreIsReliable($fixture, $home, $away)) {
                return self::withAction($decision, 'grade');
            }

            if (self::awardedGraceHasElapsed($fixture)) {
                return self::withAction($decision, 'void');
            }
        }

        return $decision;
    }

    private static function withAction(FixtureDecision $decision, string $action): FixtureDecision
    {
        return new FixtureDecision(
            fixtureId: $decision->fixtureId,
            short: $decision->short,
            action: $action,
            home: $decision->home,
            away: $decision->away,
            halftimeHome: $decision->halftimeHome,
            halftimeAway: $decision->halftimeAway,
            updatedAt: $decision->updatedAt,
        );
    }

    /**
     * AWD e WO só entram quando o placar de 90 minutos, o placar de cabeçalho
     * e o vencedor informado concordam, sem prorrogação nem pênaltis.
     *
     * @param  array<string, mixed>  $fixture
     */
    private static function awardedScoreIsReliable(array $fixture, ?int $home, ?int $away): bool
    {
        if (! self::valid($home, $away)) {
            return false;
        }

        [$goalsHome, $goalsAway] = self::pair($fixture, 'goals');
        [$extraHome, $extraAway] = self::pair($fixture, 'extratime');
        [$penaltyHome, $penaltyAway] = self::pair($fixture, 'penalty');

        if ($goalsHome !== $home || $goalsAway !== $away) {
            return false;
        }

        if ($extraHome !== null || $extraAway !== null || $penaltyHome !== null || $penaltyAway !== null) {
            return false;
        }

        return self::winnerAgrees($fixture, $home, $away);
    }

    /**
     * @param  array<string, mixed>  $fixture
     */
    private static function awardedGraceHasElapsed(array $fixture): bool
    {
        $kickoff = self::kickoff($fixture['kickoff'] ?? null);

        if ($kickoff === null) {
            return false;
        }

        $deadline = $kickoff->addHours(self::AWARDED_INCONSISTENT_GRACE_HOURS);

        return CarbonImmutable::now()->greaterThanOrEqualTo($deadline);
    }

    /**
     * @param  array<string, mixed>  $fixture
     */
    private static function goalsAgree(array $fixture, int $home, int $away): bool
    {
        [$goalsHome, $goalsAway] = self::pair($fixture, 'goals');

        if ($goalsHome === null && $goalsAway === null) {
            return true;
        }

        return $goalsHome === $home && $goalsAway === $away;
    }

    /**
     * @param  array<string, mixed>  $fixture
     */
    private static function winnerAgrees(array $fixture, int $home, int $away): bool
    {
        $winner = is_array($fixture['winner'] ?? null) ? $fixture['winner'] : [];
        $homeWinner = $winner['home'] ?? null;
        $awayWinner = $winner['away'] ?? null;

        if ($homeWinner === null && $awayWinner === null) {
            return true;
        }

        if (! is_bool($homeWinner) || ! is_bool($awayWinner)) {
            return false;
        }

        if ($home > $away) {
            return $homeWinner === true && $awayWinner === false;
        }

        if ($away > $home) {
            return $awayWinner === true && $homeWinner === false;
        }

        return $homeWinner === false && $awayWinner === false;
    }

    /**
     * @param  array<string, mixed>  $fixture
     * @return array{0: int|null, 1: int|null}
     */
    private static function pair(array $fixture, string $key): array
    {
        $node = $fixture[$key] ?? null;

        if (! is_array($node)) {
            return [null, null];
        }

        return [self::intOrNull($node['home'] ?? null), self::intOrNull($node['away'] ?? null)];
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private static function valid(?int $home, ?int $away): bool
    {
        return $home !== null && $away !== null && $home >= 0 && $away >= 0;
    }

    private static function instant(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Exige offset explícito (`Z` ou `±hh:mm`) para não interpretar o texto
     * no fuso configurado na máquina.
     */
    private static function kickoff(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/(?:Z|[+-]\d{2}:\d{2})$/i', trim($value)) !== 1) {
            return null;
        }

        return self::instant($value);
    }
}
