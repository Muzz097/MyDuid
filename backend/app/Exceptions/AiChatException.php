<?php

namespace App\Exceptions;

use App\Models\AiMessage;
use RuntimeException;
use Throwable;

class AiChatException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $statusCode = 502,
        private readonly ?AiMessage $userMessage = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * Pesan pengguna yang sudah tersimpan sebelum provider gagal, bila ada.
     */
    public function userMessage(): ?AiMessage
    {
        return $this->userMessage;
    }

    public function withUserMessage(AiMessage $userMessage): self
    {
        return new self($this->getMessage(), $this->statusCode, $userMessage, $this);
    }
}
