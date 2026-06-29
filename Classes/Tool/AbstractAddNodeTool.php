<?php
declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\Tool;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

abstract class AbstractAddNodeTool extends Tool
{
    use Trait\ContentRepositoryTrait;

    protected string $requiredNodeTypeName = '';

    protected static function createInputSchema(): ObjectSchema
    {
        return new ObjectSchema(properties: [
            'node_address' => (new ObjectSchema(
                description: 'The node_address returned from other tools',
                properties: [
                    'nodeIdentifier' => new StringSchema(description: 'UUID identifier of the node'),
                    'workspaceName' => new StringSchema(description: 'Workspace name'),
                    'dimensions' => new ObjectSchema(description: 'Dimension values, e.g. {"language": ["en_US"]}'),
                    'path' => new StringSchema(description: 'Absolute node path'),
                ]
            ))->required(),
            'node_type_name' => (new StringSchema(description: 'NodeType of the to-be-created Node'))->required(),
            'parent_node_identifier' => (new StringSchema(description: 'Identifier of the parent Node')),
            'node_name' => (new StringSchema(description: 'Node name for the new node (used as URI path segment for documents)')),
            'node_properties' => new ObjectSchema(description: 'The properties for the Node. The NodeType should be read first to make sure the properties are set correctly'),
        ]);
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $nodeAddress = $this->retrieveNodeAddress($input);
        $nodeTypeName = $input['node_type_name'] ?? '';
        $nodeProperties = $input['node_properties'] ?? [];
        $nodeName = $input['node_name'] ?? null;

        if ($nodeTypeName === '') {
            throw new \InvalidArgumentException('node_type_name is required');
        }

        $workspaceName = $this->workspaceFromNodeAddress($nodeAddress);
        $this->validateWorkspaceName($workspaceName);

        $parentNode = $this->getNodeByAddress($nodeAddress);

        $nodeType = $this->nodeTypeManager->getNodeType($nodeTypeName);
        if ($nodeType === null) {
            throw new \InvalidArgumentException("Unknown NodeType '{$nodeTypeName}'");
        }

        if (!$nodeType->isOfType($this->requiredNodeTypeName)) {
            throw new \InvalidArgumentException("NodeType '{$nodeTypeName}' is not of type '{$this->requiredNodeTypeName}'");
        }

        // The third argument of createNode() is the node identifier (string), not properties.
        // createNode() already applies node-type default values and auto-creates child nodes internally.
        $newNode = $parentNode->createNode(
            $nodeName ?? uniqid('node-'),
            $nodeType
        );

        // Set the caller-supplied properties
        foreach ($nodeProperties as $propertyName => $propertyValue) {
            $newNode->setProperty($propertyName, $propertyValue);
        }

        $newNodeAddress = $this->buildNodeAddress($newNode);

        return Content::structuredWithFallback([
            'nodeIdentifier' => $newNode->getIdentifier(),
            'nodeAddress' => $newNodeAddress,
        ]);
    }
}
