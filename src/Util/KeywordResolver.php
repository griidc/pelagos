<?php

namespace App\Util;

use App\Entity\Keyword;
use Doctrine\ORM\EntityManagerInterface;

/**
 * This is a utility class for resolving keywords into strings.
 */
class KeywordResolver
{
    /**
     * An instance of a Doctrine EntityManager class.
     *
     * @var EntityManagerInterface
     */
    protected $entityManager;

    /**
     * Class constructor for Dependency Injection.
     *
     * @param EntityManagerInterface $entityManager A Pelagos EntityManager.
     */
    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    /** 
     * Method to look up display path by keyword ID.
     */
    public function getDisplayPath(int $id): ?string
    {
        $keyword = $this->entityManager->find(Keyword::class, $id);

        return $keyword?->getDisplayPath();
    }
}
