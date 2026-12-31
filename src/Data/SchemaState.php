<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Data;

/** State of the initial schema: still changing with the model, or fixed and followed by additive files. */
enum SchemaState: string
{
    case Draft = 'draft';
    case Fixed = 'fixed';
}
