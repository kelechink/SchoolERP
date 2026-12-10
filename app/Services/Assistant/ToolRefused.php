<?php

namespace App\Services\Assistant;

/** A tool call the assistant may not make; the message is returned to the model as an error. */
class ToolRefused extends \RuntimeException {}
