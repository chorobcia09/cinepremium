<?php

namespace App\Services\Ticket;

use RuntimeException;

/** Wysyłka biletów jest niemożliwa i nie ma sensu jej ponawiać (np. konto zanonimizowane). */
class UndeliverableTicketsException extends RuntimeException {}
