<?php

namespace App\Services\Marketing;

use RuntimeException;

/**
 * A coupon that an account may not use now. The message is for that account, in its
 * language, and the code is the HTTP status to answer with.
 */
class CouponRefused extends RuntimeException {}
