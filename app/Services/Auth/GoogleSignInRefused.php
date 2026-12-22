<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * A Google sign-in that must not go through. The message is the error code sent to the frontend.
 */
class GoogleSignInRefused extends RuntimeException {}
