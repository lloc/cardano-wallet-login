<?php

declare(strict_types=1);

namespace lloc\CardanoAddress;

enum AddressType {

	case BASE;
	case POINTER;
	case ENTERPRISE;
	case REWARD;
}
