<?php

namespace App\Controller\Api;

use App\Entity\Account;
use App\Entity\Dataset;
use App\Entity\FundingOrganization;
use App\Entity\PersonResearchGroup;
use App\Entity\ResearchGroup;
use App\Enum\DatasetLifecycleStatus;
use App\Repository\DatasetRepository;
use App\Repository\FundingOrganizationRepository;
use App\Repository\PersonResearchGroupRepository;
use App\Repository\ResearchGroupRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Context\Encoder\CsvEncoderContextBuilder;
use Symfony\Component\Serializer\Context\Normalizer\ObjectNormalizerContextBuilder;
use Symfony\Component\Serializer\SerializerInterface;

class ReportController extends AbstractController
{
    private const COLD_STORAGE_SIZE_THRESHOLD = 25000000000; // 25TB
    private const COLD_STORAGE_FILE_COUNT_THRESHOLD = 5000; // 5000 files

    /**
     * Datasets and People Report.
     */
    #[Route(path: '/api/grp-datasets-people-report', name: 'pelagos_api_grp_datasets_people_report', methods: ['GET'])]
    #[IsGranted(Account::ROLE_DATA_REPOSITORY_MANAGER)]
    public function getGrpDatasetAndPeopleReport(
        ResearchGroupRepository $researchGroupRepository,
        FundingOrganizationRepository $fundingOrganizationRepository,
        SerializerInterface $serialzer,
    ): Response {
        $fundingOrganization = $fundingOrganizationRepository->findOneBy(['shortName' => 'NAS']);

        $researchGroupIds = $this->getResearchGroupsIdsByFundingOrganization($fundingOrganization);

        $researchGroups = $researchGroupRepository->findBy(['id' => $researchGroupIds], ['name' => 'ASC']);

        usort($researchGroups, function (ResearchGroup $a, ResearchGroup $b) {
            return $a->getFundingCycleName() <=> $b->getFundingCycleName();
        });

        $contextBuilder = (new ObjectNormalizerContextBuilder())
        ->withGroups(['grp-dp-report']);

        $contextBuilder = (new CsvEncoderContextBuilder())
        ->withContext($contextBuilder)
        ->withOutputUtf8Bom(true)
        ->withHeaders([
            'fundingCycleName',
            'researchGroupName',
            'approvedDifsCount',
            'submittedDatasets',
            'availableDatasets',
            'restrictedDataset',
            'peopleCount',
        ]);

        $data = $serialzer->serialize($researchGroups, 'csv', $contextBuilder->toArray());

        $csvFilename = 'GRP-Datasets-People-Report-' .
        (new \DateTime('now'))->format('Ymd\THis') .
        '.csv';

        return $this->createCsvResponse($data, $csvFilename);
    }

    /**
     * Datasets and Keywords Report. This report can be called with different serialization groups.
     */
    #[Route(path: '/api/datasets-keywords-report', name: 'pelagos_api_datasets_keywords_report', methods: ['GET'])]
    #[IsGranted(Account::ROLE_DATA_REPOSITORY_MANAGER)]
    public function getDatasetAndKeywordsReport(
        FundingOrganizationRepository $fundingOrganizationRepository,
        DatasetRepository $datasetRepository,
        SerializerInterface $serialzer,
        #[\Symfony\Component\HttpKernel\Attribute\MapQueryParameter('shortName')] ?string $shortName = null
    ): Response {
        return $this->generateDatasetAndKeywordsReport(
            $fundingOrganizationRepository,
            $datasetRepository,
            $serialzer,
            $shortName,
            'all-datasets-keywords-report'
        );
    }

    /**
     * GRP Datasets and Keywords Report
     * Generates a CSV report of GRP datasets and their associated keywords. This is specific to the NAS/GRP funding organization.
     */
    #[Route(path: '/api/grp-datasets-keywords-report', name: 'pelagos_api_grp_datasets_keywords_report', methods: ['GET'])]
    #[IsGranted(Account::ROLE_DATA_REPOSITORY_MANAGER)]
    public function getGrpDatasetsAndKeywordsReport(
        FundingOrganizationRepository $fundingOrganizationRepository,
        DatasetRepository $datasetRepository,
        SerializerInterface $serialzer,
    ): Response {
        return $this->generateDatasetAndKeywordsReport(
            $fundingOrganizationRepository,
            $datasetRepository,
            $serialzer,
            'NAS',
            'grp-datasets-keywords-report'
        );
    }

    private function generateDatasetAndKeywordsReport(
        FundingOrganizationRepository $fundingOrganizationRepository,
        DatasetRepository $datasetRepository,
        SerializerInterface $serializer,
        ?string $shortName,
        string $group,
    ): Response {
        if (null !== $shortName) {
            $fundingOrganization = $fundingOrganizationRepository->findOneBy(['shortName' => $shortName]);
            $datasets = $fundingOrganization?->getDatasets()?->toArray() ?? [];
        } else {
            $datasets = $datasetRepository->findAll();
        }

        $allowedLifecycleStatuses = [
            DatasetLifecycleStatus::RESTRICTED,
            DatasetLifecycleStatus::AVAILABLE,
            DatasetLifecycleStatus::IDENTIFIED,
            DatasetLifecycleStatus::SUBMITTED,
        ];

        $datasets = array_filter($datasets, function (Dataset $dataset) use ($allowedLifecycleStatuses) {
            return in_array($dataset->getDatasetLifecycleStatus(), $allowedLifecycleStatuses, true);
        });

        $datasets = array_values($datasets);

        usort($datasets, function (Dataset $a, Dataset $b) {
            return $a->getFundingCycleName() <=> $b->getFundingCycleName();
        });

        $contextBuilder = (new ObjectNormalizerContextBuilder())
        ->withGroups([$group]);

        $contextBuilder = (new CsvEncoderContextBuilder())
        ->withContext($contextBuilder)
        ->withOutputUtf8Bom(true)
        ->withHeaders([
            'fundingCycleName',
            'researchGroupName',
            'udi',
            'title',
            'doi',
        ]);

        $data = $serializer->serialize($datasets, 'csv', $contextBuilder->toArray());

        if ('NAS' === $shortName) {
            $csvFilename = 'GRP-Dataset-Keywords-Report-' .
            (new \DateTime('now'))->format('Ymd\THis') .
            '.csv';
        } else {
            $csvFilename = 'Dataset-Keywords-Report-' .
            (new \DateTime('now'))->format('Ymd\THis') .
            '.csv';
        }

        return $this->createCsvResponse($data, $csvFilename);
    }

    /**
     * People and Accounts Report.
     */
    #[Route(path: '/api/grp-people-accounts-report', name: 'pelagos_api_grp_accounts_people_report', methods: ['GET'])]
    #[IsGranted(Account::ROLE_DATA_REPOSITORY_MANAGER)]
    public function getGrpPeopleAndAccountsReport(
        FundingOrganizationRepository $fundingOrganizationRepository,
        PersonResearchGroupRepository $personResearchGroupRepository,
        SerializerInterface $serializer,
    ): Response {
        $fundingOrganization = $fundingOrganizationRepository->findOneBy(['shortName' => 'NAS']);

        $researchGroupIds = $this->getResearchGroupsIdsByFundingOrganization($fundingOrganization);

        $personResearchGroups = $personResearchGroupRepository->findBy(['researchGroup' => $researchGroupIds]);

        usort($personResearchGroups, function (PersonResearchGroup $a, PersonResearchGroup $b) {
            return $a->getFundingCycleName() <=> $b->getFundingCycleName();
        });

        $contextBuilder = (new ObjectNormalizerContextBuilder())
        ->withGroups(['grp-people-accounts-report']);

        $contextBuilder = (new CsvEncoderContextBuilder())
        ->withContext($contextBuilder)
        ->withOutputUtf8Bom(true)
        ->withHeaders([
            'fundingCycleName',
            'researchGroupName',
        ]);

        $data = $serializer->serialize($personResearchGroups, 'csv', $contextBuilder->toArray());

        $csvFilename = 'GRP-People-Accounts-Report-' .
        (new \DateTime('now'))->format('Ymd\THis') .
        '.csv';

        return $this->createCsvResponse($data, $csvFilename);
    }

    /**
     * Create a CSV Response.
     *
     * @param mixed  $data        the CSV data
     * @param string $csvFilename the CSV filename
     */
    private function createCsvResponse(mixed $data, string $csvFilename): Response
    {
        $response = new Response($data);

        $response->headers->set(
            'Content-disposition',
            HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $csvFilename)
        );
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Encoding', 'UTF-8');

        return $response;
    }

    /**
     * Get Research Groups IDs by Funding Organization.
     */
    private function getResearchGroupsIdsByFundingOrganization(FundingOrganization $fundingOrganization): array
    {
        $researchGroupIds = [];
        foreach ($fundingOrganization->getFundingCycles() as $fundingCycle) {
            foreach ($fundingCycle->getResearchGroups() as $researchGroup) {
                $researchGroupIds[] = $researchGroup->getId();
            }
        }

        return $researchGroupIds;
    }

    /**
     * Creates a CSV of the remotely-hosted datasets
     */
    #[Route(path: '/api/remotely-hosted-dataset-report', name: 'pelagos_api_remotely_hosted_report', methods: ['GET'])]
    #[IsGranted(Account::ROLE_DATA_REPOSITORY_MANAGER)]
    public function remotelyHostedReportCSV(DatasetRepository $datasetRepository, SerializerInterface $serializer): Response
    {
        $datasets = $datasetRepository->findAll();

        $array = [];
        foreach ($datasets as $dataset) {
            if ($dataset->IsRemotelyHosted()) {
                $array[] = $dataset;
            }
        }

        $contextBuilder = (new ObjectNormalizerContextBuilder())
        ->withGroups(['remotely-hosted-dataset-report']);

        $contextBuilder = (new CsvEncoderContextBuilder())
        ->withContext($contextBuilder)
        ->withOutputUtf8Bom(true)
        ->withAsCollection(false);

        $data = $serializer->serialize($array, 'csv', $contextBuilder->toArray());

        $csvFilename = 'RemotelyHostedDatasetReport-' .
            (new \DateTime('now'))->format('Ymd\THis') .
            '.csv';

        $response = new Response($data);

        $response->headers->set(
            'Content-disposition',
            HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $csvFilename)
        );

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Encoding', 'UTF-8');

        return $response;
    }

    /**
     * Creates a CSV report of the hot-stored datasets that should be moved to cold storage
     */
    #[Route(path: '/api/cold-storage-candidates', name: 'pelagos_api_cold_storage_candidate_report', methods: ['GET'])]
    #[IsGranted(Account::ROLE_DATA_REPOSITORY_MANAGER)]
    public function coldStorageCandidatesCSV(DatasetRepository $datasetRepository, SerializerInterface $serializer): Response
    {
        $datasets = $datasetRepository->findAll();

        $array = [];
        foreach ($datasets as $dataset) {
            // Criteria for cold storage candidates: > 25TB or > 5000 files
            if ($dataset->getTotalFileSize() > self::COLD_STORAGE_SIZE_THRESHOLD || $dataset->getNumberOfFiles() > self::COLD_STORAGE_FILE_COUNT_THRESHOLD) {
                $array[] = $dataset;
            }
        }

        $contextBuilder = (new ObjectNormalizerContextBuilder())
        ->withGroups(['cold-storage-candidate']);

        $contextBuilder = (new CsvEncoderContextBuilder())
        ->withContext($contextBuilder)
        ->withOutputUtf8Bom(false)
        ->withAsCollection(false);

        $data = $serializer->serialize($array, 'csv', $contextBuilder->toArray());

        $csvFilename = 'ColdStorageCandidateReport-' .
            (new \DateTime('now'))->format('Ymd\THis') .
            '.csv';

        $response = new Response($data);

        $response->headers->set(
            'Content-disposition',
            HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $csvFilename)
        );

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Encoding', 'UTF-8');

        return $response;
    }

    /**
     * Creates a CSV of the cold-stored datasets
     */
    #[Route(path: '/api/cold-stored-dataset-report', name: 'pelagos_api_cold_stored_report', methods: ['GET'])]
    #[IsGranted(Account::ROLE_DATA_REPOSITORY_MANAGER)]
    public function coldStoredReportCSV(DatasetRepository $datasetRepository, SerializerInterface $serializer): Response
    {
        $datasets = array_filter(
            $datasetRepository->findAll(),
            fn(Dataset $dataset): bool => $dataset->isColdStored()
        );

        $array = [];
        foreach ($datasets as $dataset) {
            $array[] = $dataset;
        }

        $contextBuilder = (new ObjectNormalizerContextBuilder())
            ->withGroups(['cold-stored-report']);

        $contextBuilder = (new CsvEncoderContextBuilder())
            ->withContext($contextBuilder)
            ->withOutputUtf8Bom(true)
            ->withAsCollection(false)
        ;

        $data = $serializer->serialize($array, 'csv', $contextBuilder->toArray());

        $csvFilename = 'ColdStoredDatasetReport-' .
            (new \DateTime('now'))->format('Ymd\THis') .
            '.csv';

        $response = new Response($data);

        $response->headers->set(
            'Content-disposition',
            HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $csvFilename)
        );

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Encoding', 'UTF-8');

        return $response;
    }
}
