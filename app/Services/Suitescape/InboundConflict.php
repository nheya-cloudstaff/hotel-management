<?php

namespace App\Services\Suitescape;

use RuntimeException;

/**
 * An inbound event that can't be applied without breaking a rule (e.g. it would overbook a room).
 */
class InboundConflict extends RuntimeException {}
