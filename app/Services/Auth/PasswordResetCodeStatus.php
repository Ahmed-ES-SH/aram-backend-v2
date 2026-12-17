<?php

namespace App\Services\Auth;

enum PasswordResetCodeStatus
{
    case Valid;
    case Invalid;
    case Expired;
}
