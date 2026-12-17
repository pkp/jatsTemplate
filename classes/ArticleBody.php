<?php

/**
 * @file ArticleBody.php
 *
 * Copyright (c) 2003-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @brief JATS xml article body element
 */

namespace APP\plugins\generic\jatsTemplate\classes;

use APP\facades\Repo;
use APP\submission\Submission;
use DOMDocument;
use DOMNode;
use HTMLPurifier;
use HTMLPurifier_Config;
use PKP\config\Config;
use PKP\galley\Galley;
use PKP\search\parsers\SearchFileParser;

class ArticleBody extends DOMDocument
{
    /**
     * Create xml body DOMNode, or null if no parseable full-text content is available.
     */
    public function create(Submission $submission): ?DOMNode
    {
        $galleys = $submission->getCurrentPublication()->getData('galleys');
        // Get HTML galleys for top of list, as they're quickest to parse
        // PDFs have second-highest priority over other file types
        $items = $galleys->reduce(function (array $carry, Galley $galley) {
            $fileType = $galley->getData('submissionFileId')
                ? Repo::submissionFile()->get((int) $galley->getData('submissionFileId'))?->getData('mimetype')
                : null;

            switch ($fileType) {
                case 'text/html':
                    $carry['html'][] = $galley;
                    break;
                case 'application/pdf':
                    $carry['pdf'][] = $galley;
                    break;
                default:
                    $carry['other'][] = $galley;
            }
            return $carry;
        }, ['html' => [], 'pdf' => [], 'other' => []]);
        $galleys = array_merge($items['html'], $items['pdf'], $items['other']);
        // Provide the full-text.
        $fileService = app()->get('file');
        $text = '';
        foreach ($galleys as $galley) {
            $galleyFile = Repo::submissionFile()->get((int) $galley->getData('submissionFileId'));
            if (!$galleyFile) {
                continue;
            }

            $filepath = $fileService->get($galleyFile->getData('fileId'))->path;
            $mimeType = $fileService->fs->mimeType($filepath);
            if (in_array($mimeType, ['text/html'])) {
                static $purifier;
                if (!$purifier) {
                    $config = HTMLPurifier_Config::createDefault();
                    $config->set('HTML.Allowed', 'p');
                    // Wraps text that was outside of a <p> tag in one
                    $config->set('AutoFormat.AutoParagraph', true);
                    $config->set('Cache.SerializerPath', 'cache');
                    $purifier = new HTMLPurifier($config);
                }
                // Remove non-paragraph content
                $text = $purifier->purify(file_get_contents(Config::getVar('files', 'files_dir') . '/' . $filepath));
                // Remove empty paragraphs
                $text = preg_replace('/<p>\W*<\/p>/u', '', $text);
            } else {
                $parser = SearchFileParser::fromFile($galleyFile);
                if ($parser && $parser->open()) {
                    while (($s = $parser->read()) !== false) {
                        $text .= $s;
                    }
                    $parser->close();

                    if (trim($text) === '') {
                        $text = '';
                    } else {
                        $text = '<p>' . htmlspecialchars($text, ENT_IGNORE | ENT_XML1 | ENT_DISALLOWED) . '</p>';
                    }
                }
            }
            // Use the first parseable galley.
            if (!empty($text)) {
                $body = $this->createElement('body');
                $fragment = $this->createDocumentFragment();
                if ($fragment->appendXML($text)) {
                    $body->appendChild($fragment);
                } else {
                    // Fall back to escaped, plain text of <p> tags if fragment appending fails
                    // E.g. &lt;p&gt; instead of <p>
                    $body->appendChild($this->createTextNode(strip_tags($text)));
                }
                return $this->appendChild($body);
            }
        }

        return null;
    }
}
