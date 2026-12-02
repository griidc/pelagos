<?php

namespace App\Controller\UI;

use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Form\FormFactoryInterface;
use App\Form\DIFType;
use App\Entity\Account;
use App\Entity\Dataset;
use App\Entity\DIF;
use App\Entity\ResearchGroup;
use App\Event\EntityEventDispatcher;
use App\Repository\DatasetRepository;
use App\Repository\FunderRepository;
use App\Repository\ResearchGroupRepository;
use App\Util\FundingOrgFilter;
use App\Util\PersonUtil;
use App\Util\Udi;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Form\SubmitButton;

/**
 * The DIF controller for the Pelagos UI App Bundle.
 */
class DIFController extends AbstractController
{
    /**
     * Redirect to DIF by research group.
     */
    #[Route(path: '/dif/{researchGroup}', name: 'pelagos_app_ui_dif_rg', requirements: ['researchGroup' => '\d+'])]
    public function difByResearchGroup(
        Request $request,
        ResearchGroup $researchGroup
    ): Response {
        $request->getSession()->set('researchGroup', $researchGroup->getId());

        return $this->redirectToRoute('pelagos_app_ui_dif_default');
    }

    /**
     * The default action for the DIF.
     */
    #[Route(path: '/dif', name: 'pelagos_app_ui_dif_default')]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function index(
        Request $request,
        FormFactoryInterface $formFactory,
        DatasetRepository $datasetRepository,
        EntityManagerInterface $entityManager,
        Udi $udiUtil,
        EntityEventDispatcher $entityEventDispatcher,
        #[MapQueryParameter] ?string $udi,
    ): Response {
        $dataset = null;
        $dif = null;
        if ($udi !== null && $udi !== '') {
            $dataset = $datasetRepository->findOneBy(['udi' => $udi]);
            if (!$dataset) {
                // add to flash bag errror message about dataset not found
                $this->addFlash('error', 'Dataset not found for UDI: ' . $udi);
            } else {
                $dif = $dataset->getDif();
            }
        }

        $session = $request->getSession();
        $researchGroupId = $session->get('researchGroup');
        $session->remove('researchGroup');

        if (!$dataset instanceof Dataset) {
            $creator = PersonUtil::getPersonFromUser($this->getUser());
            $dataset = new Dataset();
            $dataset->setCreator($creator);
            $dif = new DIF($dataset);
            $dif->setCreator($creator);
            if ($researchGroupId !== null) {
                $dif->setResearchGroup($entityManager->getRepository(ResearchGroup::class)->find($researchGroupId));
            }
        }

        $form = $formFactory->createNamed('', DIFType::class, $dif);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($dataset->getResearchGroup()->isLocked()) {
                throw new \Exception('The selected research group is locked and cannot be used. Please select a different research group.');
            }

            if ($dif->getStatus() === DIF::STATUS_SUBMITTED && !$this->isGranted('ROLE_DATA_REPOSITORY_MANAGER')) {
                throw new \Exception('You do not have permission to save this DIF.');
            }

            if ($dataset->getUdi() === null) {
                $udiUtil->mintUdi($dataset);
            }

            $extraData = $form->getExtraData();

            // Fall back to button names in extraData so the action still works without JS.
            $submitAction = $extraData['submitAction'] ?? null;
            if ($submitAction === null) {
                foreach (['saveAndSubmit', 'drpmUpdateSubmission', 'approveSubmission', 'unlockSubmission', 'saveAndContinue'] as $buttonName) {
                    if (isset($extraData[$buttonName])) {
                        $submitAction = $buttonName;
                        break;
                    }
                }
            }

            if (in_array($submitAction, ['drpmUpdateSubmission', 'approveSubmission', 'unlockSubmission'], true)) {
                $this->denyAccessUnlessGranted('ROLE_DATA_REPOSITORY_MANAGER');
            }

            switch ($submitAction) {
                case 'saveAndSubmit':
                    if ($this->isGranted('ROLE_DATA_REPOSITORY_MANAGER')) {
                        $actionDone = 'DIF submitted by a DRPM';
                        $this->addFlash('success', $actionDone);
                    }
                    $dif->submit();
                    $entityEventDispatcher->dispatch($dif, 'submitted');
                    break;
                case 'approveSubmission':
                    $dif->approve();
                    $entityEventDispatcher->dispatch($dif, 'approved');
                    $actionDone = 'DIF approved';
                    $this->addFlash('success', $actionDone);
                    break;
                case 'unlockSubmission':
                    $dif->unlock();
                    $entityEventDispatcher->dispatch($dif, 'unlocked');
                    $actionDone = 'DIF unlocked';
                    $this->addFlash('success', $actionDone);
                    break;
                case 'drpmUpdateSubmission':
                    $actionDone = 'DIF updated';
                    $this->addFlash('success', $actionDone);
                    break;
                case 'saveAndContinue':
                    $actionDone = 'DIF Saved';
                    $entityEventDispatcher->dispatch($dif, 'saved_not_submitted');
                    break;
                default:
                    break;
            }

            $entityManager->persist($dif);
            $entityManager->persist($dataset);

            $entityManager->flush();

            if ($this->isGranted('ROLE_DATA_REPOSITORY_MANAGER') && in_array($submitAction, ['approveSubmission', 'unlockSubmission', 'drpmUpdateSubmission'], true)) {
                return $this->render('DIF/drpm-dif-confirmation.html.twig', [
                    'dataset' => $dataset,
                    'actionDone' => $actionDone ?? '',
                ]);
            } else {
                return $this->render('DIF/dif-confirmation.html.twig', [
                    'dataset' => $dataset,
                ]);
            }
        }

        return $this->render(
            'DIF/dif.v2.html.twig',
            [
                'form' => $form,
                'udi' => $dataset->getUdi(),
                'status' => $dif->getStatus(),
                'isSubmittable' => $dif->isSubmittable(),
                'isDRPM' => $this->isGranted('ROLE_DATA_REPOSITORY_MANAGER'),
                'isApprovable' => $dif->isApprovable(),
                'isApproved' => $dif->isApproved(),
                'isUnlockable' => $dif->isUnlockable(),
                'isSubmitted' => $dif->isSubmitted(),
            ]
        );
    }

    /**
     * Get contacts for a specific research group.
     */
    #[Route(path: '/dif/get-research-group-contacts/{id}', name: 'pelagos_dif_get_research_group_contacts')]
    public function getResearchGroupContacts(ResearchGroup $researchGroup): Response
    {
        $contacts = [];
        foreach ($researchGroup->getPeople() as $person) {
            $contacts[] = [
                'id' => $person->getId(),
                'name' => $person->getFullName(),
                'email' => $person->getEmailAddress(),
            ];
        }

        usort($contacts, function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });

        return new JsonResponse(['Contacts' => $contacts]);
    }
}
