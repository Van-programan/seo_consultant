<?php

namespace App\DTO;

class ProductDTO
{
    public function __construct(
        public ?string $productId,
        public ?string $name,
        public ?float $price,
        public ?float $rating,
        public ?int $reviews,
        public ?string $description,
        public string $image,
        public array $attributes,
        public ?int $position
    ) {}

    public function toArray(): array
    {
        return [
            'productId' => $this->productId,
            'name' => $this->name,
            'price' => $this->price,
            'rating' => $this->rating,
            'reviews' => $this->reviews,
            'description' => $this->description,
            'image' => $this->image,
            'attributes' => $this->attributes,
            'position' => $this->position,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            productId: $data['productId'] ?? null,
            name: $data['name'] ?? null,
            price: $data['price'] ?? null,
            rating: $data['rating'] ?? null,
            reviews: $data['reviews'] ?? 0,
            description: $data['description'] ?? null,
            image: $data['image'] ?? [],
            attributes: $data['attributes'] ?? [],
            position: $data['position'] ?? null,
        );
    }
}
