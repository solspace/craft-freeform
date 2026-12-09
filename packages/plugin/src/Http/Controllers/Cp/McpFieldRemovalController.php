<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Support\Flash;
use Illuminate\Http\Request;
use Mcp\Exception\ToolCallException;
use Solspace\Freeform\Bundles\Mcp\FieldChange;
use Solspace\Freeform\Bundles\Mcp\FieldRemoval;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Symfony\Component\HttpFoundation\Response;

final class McpFieldRemovalController
{
    use ReadsRequestBody;
    use RendersCpTemplates;

    public function review(Request $request): Response
    {
        return $this->protectedReview($request, false);
    }

    public function reviewChange(Request $request): Response
    {
        return $this->protectedReview($request, true);
    }

    private function protectedReview(Request $request, bool $fieldChange): Response
    {
        $response = $this->renderReview($request, $fieldChange);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function renderReview(Request $request, bool $fieldChange): Response
    {
        $confirm = $request->isMethod('POST');
        $body = $this->body($request);
        $token = $confirm ? ($body['review'] ?? null) : $request->query('review');

        try {
            if (!\is_string($token) || ($confirm && '1' !== ($body['confirmRemoval'] ?? null))) {
                throw new ToolCallException('Confirm that you understand the consequences before proceeding.');
            }
            $impact = $fieldChange ? FieldChange::review($token, $confirm) : FieldRemoval::review($token, $confirm);
        } catch (ToolCallException $exception) {
            return $this->renderCpTemplate('freeform/forms/mcp-field-removal', ['error' => $exception->getMessage(), 'fieldChange' => $fieldChange]);
        }

        if ($confirm) {
            Flash::notice(Freeform::t($fieldChange ? 'Field change applied.' : 'Field removed. Its existing submission values are retained in the database.'));

            return $this->redirectToCp('freeform/forms/'.$impact['formId']);
        }

        return $this->renderCpTemplate('freeform/forms/mcp-field-removal', compact('impact', 'token', 'fieldChange'));
    }
}
