<?php

namespace App\Dockyard\Exceptions;

/**
 * A port the user chose for an add-on that it cannot publish: out of range,
 * used by Dockyard, or listened on by something on this Mac. Its own class
 * lets a form show the reason on the port field.
 */
class PortUnavailableException extends DockyardException {}
