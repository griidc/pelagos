<?php

namespace App\Serializer;

use App\Entity\Dataset;
use App\Util\KeywordResolver;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class DatasetNormalizer implements NormalizerInterface
{
    public function __construct(
        #[Autowire(service: 'serializer.normalizer.object')]
        private NormalizerInterface $normalizer,
        private KeywordResolver $keywordResolver,
    ) {
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): array|\ArrayObject|bool|float|int|string|null
    {
        $normalized = $this->normalizer->normalize($data, $format, $context);
        if ($data instanceof Dataset && is_array($normalized) && isset($normalized['landingPage'])) {
            $groups = $context['groups'] ?? [];

            $host = match ($groups) {
                ['grp-datasets-keywords-report'] => 'grp.griidc.org',
                ['all-datasets-keywords-report'] => 'data.griidc.org',
                default => 'data.griidc.org',
            };

            $udi = $data->getUdi();
            $normalized['landingPage'] = 'https://' . $host . '/data/' . $udi;
        }

        if ($data instanceof Dataset && is_array($normalized)) {
            foreach (['anzsrcKeywords', 'gcmdKeywords'] as $keywordField) {
                if (!isset($normalized[$keywordField]) || !is_array($normalized[$keywordField])) {
                    continue;
                }

                $paths = [];
                foreach ($normalized[$keywordField] as $keywordId) {
                    if (!is_int($keywordId)) {
                        continue;
                    }

                    $displayPath = $this->keywordResolver->getDisplayPath($keywordId);
                    if (null !== $displayPath && '' !== trim($displayPath)) {
                        // Remove root GCMD taxonomy prefixes so reports contain only the meaningful path.
                        if ('gcmdKeywords' === $keywordField) {
                            $displayPath = preg_replace('/^(?:Science Keywords(?:\s*>\s*|$))?(?:Earth Science(?:\s*>\s*|$))?/i', '', $displayPath) ?? $displayPath;
                        }

                        if ('' !== trim($displayPath)) {
                            $paths[] = $displayPath;
                        }
                    }
                }

                $normalized[$keywordField] = implode('|', $paths);
            }
        }

        return $normalized;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Dataset;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            Dataset::class => true,
        ];
    }
}
