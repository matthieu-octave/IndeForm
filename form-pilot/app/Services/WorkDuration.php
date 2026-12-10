<?php

namespace App\Services;

use App\Models\BusinessProfile;
use App\Models\Client;

/**
 * Durée facturable d'un créneau : l'écart entre début et fin, moins la pause méridienne
 * quand le créneau l'englobe (commence avant et finit après). Une matinée 9h-13h ou un
 * après-midi 13h-17h ne sont donc pas touchés ; une journée 9h-17h compte 7 h.
 * La pause est celle du client quand sa fiche en indique une, sinon celle du Profil de l'entreprise.
 */
class WorkDuration
{
    /** @var array<int, array{0: ?string, 1: ?string}> */
    private array $breaks = [];

    /** @var array<int, ?array{0: string, 1: string}> */
    private array $clientBreaks = [];

    public function minutes(int $userId, string $startsAt, string $endsAt, ?int $clientId = null): int
    {
        $start = self::toMinutes($startsAt);
        $end = self::toMinutes($endsAt);
        $raw = max(0, $end - $start);

        return $raw - $this->breakMinutes($userId, $start, $end, $clientId);
    }

    /** Minutes de pause déduites pour ce créneau (0 si la pause n'est pas englobée). */
    public function deducted(int $userId, string $startsAt, string $endsAt, ?int $clientId = null): int
    {
        return $this->breakMinutes($userId, self::toMinutes($startsAt), self::toMinutes($endsAt), $clientId);
    }

    /** @return array{0: ?string, 1: ?string} début et fin de la pause, ou [null, null] si désactivée */
    public function breakFor(int $userId, ?int $clientId = null): array
    {
        if ($clientId !== null) {
            if (! array_key_exists($clientId, $this->clientBreaks)) {
                $client = Client::forUser($userId)->find($clientId);
                $this->clientBreaks[$clientId] = $client?->hasOwnLunchBreak()
                    ? [$client->lunch_break_start, $client->lunch_break_end]
                    : null;
            }

            if ($this->clientBreaks[$clientId] !== null) {
                return $this->clientBreaks[$clientId];
            }
        }

        if (! array_key_exists($userId, $this->breaks)) {
            $profile = BusinessProfile::forUser($userId)->first();

            $this->breaks[$userId] = $profile
                ? [$profile->lunch_break_start, $profile->lunch_break_end]
                : [config('formpilot.lunch_break.start'), config('formpilot.lunch_break.end')];
        }

        return $this->breaks[$userId];
    }

    public function forget(int $userId): void
    {
        unset($this->breaks[$userId]);
        $this->clientBreaks = [];
    }

    private function breakMinutes(int $userId, int $start, int $end, ?int $clientId): int
    {
        [$breakStart, $breakEnd] = $this->breakFor($userId, $clientId);

        if (blank($breakStart) || blank($breakEnd)) {
            return 0;
        }

        $from = self::toMinutes($breakStart);
        $to = self::toMinutes($breakEnd);

        return $to > $from && $start < $from && $end > $to ? $to - $from : 0;
    }

    private static function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $hours * 60 + $minutes;
    }
}
