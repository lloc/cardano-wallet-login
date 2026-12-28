<?php

declare(strict_types=1);

namespace lloc\CardanoAddress;

final class InvalidAddress extends \InvalidArgumentException {

	public function __construct( public readonly InvalidAddressReason $reason ) {
		parent::__construct( sprintf( 'Invalid Cardano address: %s', $reason->value ) );
	}
}
