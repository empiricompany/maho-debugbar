<?php

/**
 * Read-only JSON endpoint for persisted debug bar profiles.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_ProfileController extends Mage_Core_Controller_Front_Action
{
    #[\Override]
    protected ?array $_publicActions = ['view', 'list', 'explain', 'result', 'platform', 'tool'];

    #[\Maho\Config\Route(
        '/debugbar/profile/{id}',
        name: 'mm_debugbar_profile',
        methods: ['GET'],
        requirements: ['id' => '[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}'],
    )]
    public function viewAction(): void
    {
        $response = $this->getResponse();
        if (!$response instanceof Mage_Core_Controller_Response_Http) {
            return;
        }

        $helper = Mage::helper('debugbar');

        if (!$helper->isAuthorized()) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }

        $request = $this->getRequest();
        $id = $request !== null ? (string) $request->getParam('id') : '';
        if (!$helper->isValidProfileId($id)) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }

        $profile = (new MM_DebugBar_Model_Storage())->load($id);
        if ($profile === null) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }

        $this->respondJson($response, 200, $profile);
    }

    #[\Maho\Config\Route(
        '/debugbar/profiles',
        name: 'mm_debugbar_profiles',
        methods: ['GET'],
    )]
    public function listAction(): void
    {
        $response = $this->getResponse();
        if (!$response instanceof Mage_Core_Controller_Response_Http) {
            return;
        }

        if (!Mage::helper('debugbar')->isAuthorized()) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }

        $request = $this->getRequest();
        $methodFilter = strtoupper(trim($request !== null ? (string) $request->getParam('method', '') : ''));
        $pathFilter = trim($request !== null ? (string) $request->getParam('path', '') : '');
        $issuesOnly = $request !== null && (string) $request->getParam('issues', '') === '1';
        $limit = max(1, min(100, $request !== null ? (int) $request->getParam('limit', 20) : 20));

        $profiles = [];
        foreach ((new MM_DebugBar_Model_Storage())->listProfiles(100) as $profile) {
            $profileRequest = is_array($profile['request']) ? $profile['request'] : [];
            $meta = is_array($profile['meta']) ? $profile['meta'] : [];
            $queries = is_array($profile['queries']) ? $profile['queries'] : [];
            $method = (string) ($profileRequest['method'] ?? '');
            $path = (string) ($profileRequest['path'] ?? '');
            $findingsCount = (int) ($profile['findings'] ?? 0);
            if ($methodFilter !== '' && strtoupper($method) !== $methodFilter) {
                continue;
            }
            if ($pathFilter !== '' && stripos($path, $pathFilter) === false) {
                continue;
            }
            if ($issuesOnly && $findingsCount === 0) {
                continue;
            }
            $profiles[] = [
                'id' => (string) $profile['id'],
                'captured_at' => gmdate('c', (int) $profile['captured_at']),
                'method' => $method,
                'path' => $path,
                'status_code' => (int) ($profileRequest['status_code'] ?? 0),
                'area' => (string) ($profileRequest['area'] ?? ''),
                'duration_ms' => (float) ($meta['duration_ms'] ?? 0),
                'queries' => (int) ($queries['count'] ?? 0),
                'repeated_groups' => (int) ($queries['repeated_groups'] ?? 0),
                'findings' => $findingsCount,
                'size' => (int) ($profile['size'] ?? 0),
            ];
            if (count($profiles) >= $limit) {
                break;
            }
        }

        $this->respondJson($response, 200, ['profiles' => $profiles, 'count' => count($profiles)]);
    }

    #[\Maho\Config\Route(
        '/debugbar/explain/{id}/{seq}',
        name: 'mm_debugbar_explain',
        methods: ['GET'],
        requirements: [
            'id' => '[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}',
            'seq' => '[0-9]+',
        ],
    )]
    public function explainAction(): void
    {
        $response = $this->getResponse();
        if (!$response instanceof Mage_Core_Controller_Response_Http) {
            return;
        }

        $helper = Mage::helper('debugbar');
        if (!$helper->isAuthorized()) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }

        $request = $this->getRequest();
        $id = $request !== null ? (string) $request->getParam('id') : '';
        $sequence = $request !== null ? (int) $request->getParam('seq') : 0;
        if (!$helper->isValidProfileId($id) || $sequence <= 0) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }

        $profile = (new MM_DebugBar_Model_Storage())->load($id);
        if ($profile === null) {
            $this->respondJson($response, 404, ['error' => 'Profile not found or expired.']);
            return;
        }

        try {
            $result = (new MM_DebugBar_Model_Explainer())->explain($profile, $sequence);
            $this->respondJson($response, 200, $result);
        } catch (\Throwable $e) {
            $bounds = new MM_DebugBar_Model_Bounds($helper);
            $this->respondJson($response, 422, ['error' => $bounds->message($e->getMessage())]);
        }
    }

    #[\Maho\Config\Route(
        '/debugbar/result/{id}/{seq}',
        name: 'mm_debugbar_result',
        methods: ['GET'],
        requirements: [
            'id' => '[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}',
            'seq' => '[0-9]+',
        ],
    )]
    public function resultAction(): void
    {
        $response = $this->getResponse();
        if (!$response instanceof Mage_Core_Controller_Response_Http) {
            return;
        }
        $helper = Mage::helper('debugbar');
        if (!$helper->isAuthorized()) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }
        $request = $this->getRequest();
        $id = $request !== null ? (string) $request->getParam('id') : '';
        $sequence = $request !== null ? (int) $request->getParam('seq') : 0;
        if (!$helper->isValidProfileId($id) || $sequence <= 0) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }
        $profile = (new MM_DebugBar_Model_Storage())->load($id);
        if ($profile === null) {
            $this->respondJson($response, 404, ['error' => 'Profile not found or expired.']);
            return;
        }
        try {
            $result = (new MM_DebugBar_Model_Explainer())->runQuery($profile, $sequence, 100);
            $this->respondJson($response, 200, $result);
        } catch (\Throwable $e) {
            $this->respondJson($response, 422, ['error' => (string) $e->getMessage()]);
        }
    }

    #[\Maho\Config\Route(
        '/debugbar/platform',
        name: 'mm_debugbar_platform',
        methods: ['GET'],
    )]
    public function platformAction(): void
    {
        $response = $this->getResponse();
        if (!$response instanceof Mage_Core_Controller_Response_Http) {
            return;
        }
        if (!Mage::helper('debugbar')->isAuthorized()) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }
        try {
            $this->respondJson($response, 200, (new MM_DebugBar_Model_Platform())->getInfo());
        } catch (\Throwable $e) {
            $this->respondJson($response, 422, ['error' => (string) $e->getMessage()]);
        }
    }

    #[\Maho\Config\Route(
        '/debugbar/tool/{action}/{id}/{token}',
        name: 'mm_debugbar_tool',
        methods: ['GET'],
        requirements: [
            'action' => '[a-z-]+',
            'id' => '[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}',
            'token' => '[a-f0-9]{64}',
        ],
    )]
    public function toolAction(): void
    {
        $response = $this->getResponse();
        if (!$response instanceof Mage_Core_Controller_Response_Http) {
            return;
        }
        $helper = Mage::helper('debugbar');
        if (!$helper->isAuthorized()) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }
        $request = $this->getRequest();
        $action = $request !== null ? (string) $request->getParam('action') : '';
        $id = $request !== null ? (string) $request->getParam('id') : '';
        $token = $request !== null ? (string) $request->getParam('token') : '';
        if (!in_array($action, ['flush-cache', 'template-hints-on', 'template-hints-off', 'clear-history', 'persistent-history-on', 'persistent-history-off'], true)
            || !$helper->isValidProfileId($id)
            || !MM_DebugBar_Model_ActionToken::verify($action, $id, $token)
        ) {
            $this->respondJson($response, 404, ['error' => 'Not found']);
            return;
        }
        try {
            $result = (new MM_DebugBar_Model_Platform())->runAction($action);
            $this->respondJson($response, 200, $result);
        } catch (\Throwable $e) {
            $this->respondJson($response, 422, ['error' => (string) $e->getMessage()]);
        }
    }

    private function respondJson(Mage_Core_Controller_Response_Http $response, int $status, array $payload): void
    {
        $response->setHttpResponseCode($status);
        $response->setHeader('Content-Type', 'application/json; charset=UTF-8', true);
        $response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true);
        $response->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
        $response->setBody(Mage::helper('core')->jsonEncode($payload));
    }
}
