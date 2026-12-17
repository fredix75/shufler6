<?php

namespace App\Dto;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

final class MusicQuery
{
    public function __construct(
        public readonly ?string $auteur,

        public readonly ?string $artist,

        public readonly ?string $album,

        public readonly ?array $genres,

        #[Assert\Regex(pattern: '/^\d{4}(-\d{4})?$/')]
        public readonly ?string $annee,

        public readonly ?string $search,

        #[Assert\PositiveOrZero]
        #[Assert\Range(min: 0, max: 5)]
        public readonly ?int $note,

        public readonly ?bool $random,

        public readonly ?bool $isModal,

        #[SerializedName('is_disambiguate')]
        private ?bool $isDisambiguate,
    ) {}

    public function isDisambiguate(): ?bool
    {
        return $this->isDisambiguate;
    }

    public function setDisambiguate(?bool $isDisambiguate): void
    {
        $this->isDisambiguate = $isDisambiguate;
    }


}
