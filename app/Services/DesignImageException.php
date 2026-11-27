<?php

namespace App\Services;

/** A source image that cannot be turned into library thumbnails (bad format, too big, corrupt...). */
class DesignImageException extends \RuntimeException
{
}
