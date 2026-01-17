<?php

namespace App\Controller;

use App\Entity\ScanResult;
use App\Entity\User;
use App\Repository\ScanResultRepository;
use App\Service\GroqAnalyzerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/scanner', name: 'scanner_')]
#[IsGranted('ROLE_USER')]
class CodeScannerController extends AbstractController
{
    public function __construct(
        private GroqAnalyzerService $groqAnalyzer,
        private EntityManagerInterface $em,
        private ScanResultRepository $scanResultRepository
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $recentScans = $this->scanResultRepository->findRecentByUser($user, 5);
        $totalScans = $this->scanResultRepository->countByUser($user);
        $averageScore = $this->scanResultRepository->getAverageScoreByUser($user);

        return $this->render('scanner/index.html.twig', [
            'recentScans' => $recentScans,
            'totalScans' => $totalScans,
            'averageScore' => $averageScore,
        ]);
    }

    #[Route('/analyze', name: 'analyze', methods: ['POST'])]
    public function analyze(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        
        $code = $request->request->get('code') ?? $request->getContent();
        $language = $request->request->get('language', 'php');

        if (empty($code)) {
            return $this->json([
                'success' => false,
                'error' => 'Le code source est requis'
            ], 400);
        }

        // Limiter la taille du code
        if (strlen($code) > 50000) {
            return $this->json([
                'success' => false,
                'error' => 'Le code est trop long (maximum 50 000 caractères)'
            ], 400);
        }

        // Créer un nouvel enregistrement de scan
        $scanResult = new ScanResult();
        $scanResult->setUser($user);
        $scanResult->setCode($code);
        $scanResult->setLanguage($language);

        try {
            // Analyser le code avec Groq
            $result = $this->groqAnalyzer->analyzeCode($code, $language);

            // Sauvegarder les résultats
            $scanResult->setSuccess(true);
            $scanResult->setVulnerabilities($result['vulnerabilities'] ?? []);
            $scanResult->setSummary($result['summary'] ?? null);
            $scanResult->setScore($result['score'] ?? null);
            $scanResult->setRecommendations($result['recommendations'] ?? []);
            $scanResult->setModelUsed($result['model_used'] ?? null);
            $scanResult->setRawResult($result);

            $this->em->persist($scanResult);
            $this->em->flush();

            return $this->json([
                'success' => true,
                'scan_id' => $scanResult->getId(),
                'result' => $result
            ]);

        } catch (\Exception $e) {
            // Enregistrer l'erreur
            $scanResult->setSuccess(false);
            $scanResult->setErrorMessage($e->getMessage());
            
            $this->em->persist($scanResult);
            $this->em->flush();

            return $this->json([
                'success' => false,
                'error' => $e->getMessage(),
                'scan_id' => $scanResult->getId()
            ], 500);
        }
    }

    #[Route('/result/{id}', name: 'result', methods: ['GET'])]
    public function result(int $id): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        $scanResult = $this->scanResultRepository->find($id);

        if (!$scanResult) {
            throw $this->createNotFoundException('Résultat d\'analyse non trouvé');
        }

        // Vérifier que l'utilisateur est propriétaire du scan
        if ($scanResult->getUser() !== $user && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à ce résultat');
        }

        return $this->render('scanner/result.html.twig', [
            'scan' => $scanResult,
        ]);
    }

    #[Route('/history', name: 'history', methods: ['GET'])]
    public function history(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        $scans = $this->scanResultRepository->findBy(
            ['user' => $user],
            ['createdAt' => 'DESC'],
            $limit,
            $offset
        );

        $total = $this->scanResultRepository->countByUser($user);
        $totalPages = (int) ceil($total / $limit);

        return $this->render('scanner/history.html.twig', [
            'scans' => $scans,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
        ]);
    }
}