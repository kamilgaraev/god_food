<?php
declare(strict_types=1);
namespace Theobroma\Commerce\Shipping;

final class MissingProductWeight extends \InvalidArgumentException
{
    public function __construct(private readonly int $id, private readonly string $name)
    {
        parent::__construct('Missing shipping weight for product ' . $id);
    }
    public function productId(): int { return $this->id; }
    public function productName(): string { return $this->name; }
}
