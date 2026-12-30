<?php

namespace potrans\translator;

/**
 * Translation service refused the request because of too many requests, it can be sent again later
 */
class RateLimitException extends \RuntimeException {

	public static function from(\Throwable $error): self {
		return new self($error->getMessage(), (int) $error->getCode(), $error);
	}
}
