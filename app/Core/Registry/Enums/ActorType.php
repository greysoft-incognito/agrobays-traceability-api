<?php

namespace App\Core\Registry\Enums;

enum ActorType: string
{
    case PRODUCER = 'producer';
    case AGGREGATOR = 'aggregator';
    case PROCESSOR = 'processor';
    case DISTRIBUTOR = 'distributor';
    case TRANSPORTER = 'transporter';
    case BUYER = 'buyer';
    case AGENT = 'agent';

    public function label(): string
    {
        return str($this->value)->headline()->toString();
    }
}
