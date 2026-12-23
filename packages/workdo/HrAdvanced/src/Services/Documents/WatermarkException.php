<?php

namespace Workdo\HrAdvanced\Services\Documents;

/** The scan cannot be watermarked (type, size or unreadable). The message is safe to show to the user. */
class WatermarkException extends \RuntimeException
{
}
