<?php

/**
 * Request lifecycle, block, layout, email, exception and response observers.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MM_DebugBar
 */

declare(strict_types=1);

class MM_DebugBar_Model_Observer
{
    #[Maho\Config\Observer('controller_front_init_before')]
    public function onFrontInitBefore(\Maho\Event\Observer $observer): void
    {
        MM_DebugBar_Model_Recorder::getInstance()->start();
    }

    #[Maho\Config\Observer('controller_front_dispatch_before')]
    public function onFrontDispatchBefore(\Maho\Event\Observer $observer): void
    {
        MM_DebugBar_Model_Recorder::getInstance()->start();
    }

    #[Maho\Config\Observer('core_block_abstract_to_html_before')]
    public function onBlockBefore(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }

        $event = $observer->getEvent();
        if ($event === null) {
            return;
        }

        $block = $event->getBlock();
        if ($block instanceof Mage_Core_Block_Abstract) {
            MM_DebugBar_Model_Recorder::getInstance()->startBlock($block);
        }
    }

    #[Maho\Config\Observer('core_block_abstract_to_html_after')]
    public function onBlockAfter(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }

        $event = $observer->getEvent();
        if ($event === null) {
            return;
        }

        $block = $event->getBlock();
        if ($block instanceof Mage_Core_Block_Abstract) {
            MM_DebugBar_Model_Recorder::getInstance()->endBlock($block);
        }
    }

    #[Maho\Config\Observer('controller_action_layout_generate_blocks_after')]
    public function onLayoutGenerateBlocksAfter(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }

        $event = $observer->getEvent();
        if ($event === null) {
            return;
        }

        $layout = $event->getLayout();
        if ($layout instanceof Mage_Core_Model_Layout) {
            MM_DebugBar_Model_Recorder::getInstance()->setLayout($layout);
        }
    }

    #[Maho\Config\Observer('http_response_send_before')]
    public function onHttpResponseSendBefore(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }

        $event = $observer->getEvent();
        if ($event === null) {
            return;
        }

        $response = $event->getResponse();
        if (!$response instanceof Mage_Core_Controller_Response_Http) {
            return;
        }

        $recorder = MM_DebugBar_Model_Recorder::getInstance();
        $id = $recorder->finalize($response, true);
        if ($id === null || $id === '') {
            return;
        }

        try {
            $response->setHeader('X-Maho-Debugbar-Profile', $id, true);
        } catch (\Throwable) {
        }

        $this->injectToolbar($response, $id);

        try {
            Mage::dispatchEvent('maho_debugbar_profile_ready', [
                'profile_id' => $id,
                'response' => $response,
            ]);
        } catch (\Throwable) {
        }
    }

    #[Maho\Config\Observer('email_template_filter_after')]
    public function onEmailTemplateFilterAfter(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }
        $event = $observer->getEvent();
        if ($event === null) {
            return;
        }
        try {
            $template = $event->getTemplate();
            $transport = $event->getTransport();
            if (!$template instanceof Mage_Core_Model_Email_Template || !$transport instanceof \Maho\DataObject) {
                return;
            }
            $html = (string) ($transport->getData('html') ?? '');
            MM_DebugBar_Model_Recorder::getInstance()->setEmailBody(spl_object_id($template), $html);
        } catch (\Throwable) {
        }
    }

    #[Maho\Config\Observer('model_load_after')]
    public function onModelLoadAfter(\Maho\Event\Observer $observer): void
    {
        $this->recordModelFromEvent($observer, 'load');
    }

    #[Maho\Config\Observer('model_save_after')]
    public function onModelSaveAfter(\Maho\Event\Observer $observer): void
    {
        $this->recordModelFromEvent($observer, 'save');
    }

    #[Maho\Config\Observer('model_delete_after')]
    public function onModelDeleteAfter(\Maho\Event\Observer $observer): void
    {
        $this->recordModelFromEvent($observer, 'delete');
    }

    private function recordModelFromEvent(\Maho\Event\Observer $observer, string $operation): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }
        $event = $observer->getEvent();
        $model = $event !== null ? $event->getObject() : null;
        if ($model instanceof Mage_Core_Model_Abstract) {
            MM_DebugBar_Model_Recorder::getInstance()->recordModel($operation, $model);
        }
    }

    #[Maho\Config\Observer('core_collection_abstract_load_before')]
    public function onCollectionLoadBefore(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }
        $collection = $observer->getEvent()?->getCollection();
        if (is_object($collection)) {
            MM_DebugBar_Model_Recorder::getInstance()->startCollection($collection, 'db');
        }
    }

    #[Maho\Config\Observer('core_collection_abstract_load_after')]
    public function onCollectionLoadAfter(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }
        $collection = $observer->getEvent()?->getCollection();
        if (is_object($collection)) {
            MM_DebugBar_Model_Recorder::getInstance()->endCollection($collection);
        }
    }

    #[Maho\Config\Observer('eav_collection_abstract_load_before')]
    public function onEavCollectionLoadBefore(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }
        $collection = $observer->getEvent()?->getCollection();
        if (is_object($collection)) {
            MM_DebugBar_Model_Recorder::getInstance()->startCollection($collection, 'eav');
        }
    }

    #[Maho\Config\Observer('email_template_dispatch_before')]
    public function onEmailTemplateDispatchBefore(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }

        try {
            $event = $observer->getEvent();
            if ($event === null) {
                return;
            }

            $template = $event->getTemplate();
            if (!$template instanceof Mage_Core_Model_Email_Template) {
                return;
            }

            $recorder = MM_DebugBar_Model_Recorder::getInstance();
            $bounds = $recorder->getBounds() ?? new MM_DebugBar_Model_Bounds(Mage::helper('debugbar'));
            $variables = $event->getVariables();
            $variables = is_array($variables) ? $variables : [];
            $headers = $event->getHeaders();

            $subject = '';
            try {
                $subject = (string) $template->getProcessedTemplateSubject($variables);
            } catch (\Throwable) {
                try {
                    $subject = (string) $template->getTemplateSubject();
                } catch (\Throwable) {
                }
            }

            $storeId = 0;
            try {
                if (isset($variables['store']) && $variables['store'] instanceof Mage_Core_Model_Store) {
                    $storeId = (int) $variables['store']->getId();
                } else {
                    $storeId = (int) Mage::app()->getStore()->getId();
                }
            } catch (\Throwable) {
            }

            $recipient = '';
            if (isset($variables['email']) && is_string($variables['email'])) {
                $recipient = $variables['email'];
            }

            $templateIdValue = $template->getTemplateId();
            $templateId = is_numeric($templateIdValue) ? (int) $templateIdValue : null;
            $emailBody = $recorder->takeEmailBody(spl_object_id($template));

            $recorder->recordEmail([
                'body' => $emailBody['body'],
                'body_truncated' => $emailBody['truncated'],
                'template_id' => $templateId,
                'template_code' => $bounds->truncate((string) $template->getTemplateCode(), 200),
                'subject' => $bounds->message($subject),
                'recipient' => $bounds->truncate($recipient, 300),
                'sender_email' => $bounds->truncate((string) $template->getSenderEmail(), 300),
                'sender_name' => $bounds->truncate((string) $template->getSenderName(), 200),
                'is_plain' => $template->isPlain(),
                'store_id' => $storeId,
                'variables' => $bounds->sanitizeValue($variables, 0, 30),
                'headers' => $headers instanceof \Maho\DataObject
                    ? $bounds->sanitizeValue($headers->getData(), 0, 20)
                    : [],
            ]);
        } catch (\Throwable) {
        }
    }

    #[Maho\Config\Observer('mage_run_exception')]
    public function onMageRunException(\Maho\Event\Observer $observer): void
    {
        $this->recordEventException($observer);
    }

    #[Maho\Config\Observer('mage_run_installed_exception')]
    public function onMageRunInstalledException(\Maho\Event\Observer $observer): void
    {
        $this->recordEventException($observer);
    }

    private function recordEventException(\Maho\Event\Observer $observer): void
    {
        if (!MM_DebugBar_Model_Recorder::isActive()) {
            return;
        }

        $event = $observer->getEvent();
        $exception = $event !== null ? $event->getException() : null;
        if ($exception instanceof \Throwable) {
            MM_DebugBar_Model_Recorder::getInstance()->recordException($exception);
        }
    }

    private function injectToolbar(Mage_Core_Controller_Response_Http $response, string $id): void
    {
        try {
            if ($response->isRedirect()) {
                return;
            }

            $contentType = '';
            foreach ($response->getHeaders() as $header) {
                if (strtolower((string) ($header['name'] ?? '')) === 'content-type') {
                    $contentType = strtolower((string) ($header['value'] ?? ''));
                    break;
                }
            }
            if (!str_contains($contentType, 'text/html')) {
                return;
            }

            $status = $response->getHttpResponseCode();
            if (in_array($status, [204, 304], true)) {
                return;
            }

            $body = (string) $response->getBody();
            if ($body === '' || str_contains($body, 'maho-debugbar:start')) {
                return;
            }

            // Only inject into full HTML documents. Admin and storefront AJAX
            // fragments can also be served as text/html and must not receive a
            // second toolbar host.
            if (stripos($body, '<html') === false) {
                return;
            }
            $position = strripos($body, '</body>');
            if ($position === false) {
                return;
            }

            $toolbar = Mage::helper('debugbar')->getToolbarHtml($id);
            if ($toolbar === '') {
                return;
            }

            $response->setBody(substr($body, 0, $position) . $toolbar . substr($body, $position));
        } catch (\Throwable) {
        }
    }
}
