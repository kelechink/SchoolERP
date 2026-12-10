<?php

namespace App\Services\Inventory;

/** A stock change that would break a rule (negative stock, a used pickup code...). The message is shown to staff. */
class StockException extends \RuntimeException {}
