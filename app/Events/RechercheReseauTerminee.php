<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class RechercheReseauTerminee implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<int, string>  $absents
     */
    public function __construct(
        public readonly string $identifiant,
        public readonly int $interroges,
        public readonly int $ontRepondu,
        public readonly array $absents,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("recherche-reseau.{$this->identifiant}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'terminee';
    }

    /**
     * @return array{identifiant: string, interroges: int, ont_repondu: int, absents: array<int, string>}
     */
    public function broadcastWith(): array
    {
        return [
            'identifiant' => $this->identifiant,
            'interroges' => $this->interroges,
            'ont_repondu' => $this->ontRepondu,
            'absents' => $this->absents,
        ];
    }
}
