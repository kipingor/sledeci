<?php

namespace App\Services\Outreach;

use RuntimeException;

/** An email was not sent; the message is written for the owner. */
class OutreachException extends RuntimeException {}
