<?php

namespace App\Events;

use Native\Desktop\Events\Notifications\NotificationClicked;

/**
 * A click on the notification that announced how an operation ended. Its
 * reference is the operation's key.
 */
class OperationNotificationClicked extends NotificationClicked {}
