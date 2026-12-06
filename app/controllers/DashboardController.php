<?php
/**
 * العواطلية - Dashboard Controller
 */

class DashboardController
{
    public function index()
    {
        Auth::requireRole('user');
        MLService::ensureSchema();

        $jobModel = new Job();
        $appModel = new Application();
        $userModel = new User();

        $user = $userModel->getProfile(Auth::id());
        $shouldAutoSegment = false;
        if ($user) {
            $hasData = MLService::hasCandidateData(Auth::id(), $user);
            if (!$hasData && isset($user['MLSegmentID'])) {
                // Fast SQL cleanup for stale default segment when account has no CV/Bio yet
                MLService::clearCandidateSegment(Auth::id());
                $user['MLSegmentID'] = null;
                $user['MLSegmentName'] = null;
                $user['MLSegmentDesc'] = null;
            } elseif ($hasData && !isset($user['MLSegmentID'])) {
                // Defer ML segmentation to async background request after page renders
                $shouldAutoSegment = true;
            }
        }
        $recentJobs = $jobModel->getActive();
        $applications = $appModel->getByUser(Auth::id());

        // Stats
        $stats = [
            'total_applications' => count($applications),
            'pending' => count(array_filter($applications, fn($a) => $a['Status'] === 'pending')),
            'accepted' => count(array_filter($applications, fn($a) => in_array($a['Status'], ['accepted', 'interview']))),
            'rejected' => count(array_filter($applications, fn($a) => $a['Status'] === 'rejected')),
        ];

        // Upcoming interviews for the candidate
        $upcomingInterviews = array_values(array_filter($applications, function($a) {
            return !empty($a['InterviewDate']) && strtotime($a['InterviewDate']) > time() && in_array($a['Status'], ['interview', 'accepted']);
        }));

        require __DIR__ . '/../views/dashboard/index.php';
    }
}
