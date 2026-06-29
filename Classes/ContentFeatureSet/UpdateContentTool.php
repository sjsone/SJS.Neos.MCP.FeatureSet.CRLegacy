<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\ContentFeatureSet;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\AnySchema;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

class UpdateContentTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    #[Flow\Inject]
    protected PersistenceManagerInterface $persistenceManager;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'update_content',
            description: 'Updates properties on an existing content node',
            inputSchema: new ObjectSchema(properties: [
                'node_address' => (new ObjectSchema(
                    description: 'The node_address returned from other tools',
                    properties: [
                        'nodeIdentifier' => new StringSchema(),
                        'workspaceName' => new StringSchema(),
                        'dimensions' => new ObjectSchema(),
                        'path' => new StringSchema(),
                    ]
                ))->required(),
                'property_name' => (new StringSchema(description: 'The property name to update'))->required(),
                'property_value' => (new AnySchema(
                    description: 'The value of the property. Can be either a string for simple values or an object for more complex ones like images and other entities',
                    options: [
                        new StringSchema(),
                        new ObjectSchema()
                    ]
                ))->required(),
            ]),
            annotations: new Annotations(
                title: 'Update Content',
                idempotentHint: true
            ),
            featureSet: $featureSet
        );
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $propertyName = $input['property_name'] ?? '';
        $propertyValue = $input['property_value'] ?? null;
        $nodeAddress = $this->retrieveNodeAddress($input);

        if (!\is_string($propertyName) || $propertyName === '') {
            throw new \InvalidArgumentException('property_name must be a non-empty string');
        }

        $workspaceName = $this->workspaceFromNodeAddress($nodeAddress);
        $this->validateWorkspaceName($workspaceName);

        $node = $this->getNodeByAddress($nodeAddress);
        $nodeType = $node->getNodeType();

        // Legacy NodeType has no hasProperty(); check the configured properties array instead.
        if (!\array_key_exists($propertyName, $nodeType->getProperties())) {
            throw new \InvalidArgumentException("Node of type {$nodeType->getName()} does not have property with name: '{$propertyName}'");
        }

        $propertyType = $nodeType->getPropertyType($propertyName);

        // Cleanup string values
        if ($propertyType === 'string' && \is_string($propertyValue)) {
            $propertyValue = \str_replace('\\"', '"', $propertyValue);
            $propertyValue = \str_replace('<\/p>', '</p>', $propertyValue);
        }

        // Handle DateTime properties
        if (\is_a($propertyType, \DateTimeInterface::class, true) && \is_string($propertyValue)) {
            $propertyValue = new \DateTimeImmutable($propertyValue);
        }

        // Handle entity references
        if ((\class_exists($propertyType) || \interface_exists($propertyType)) && \is_array($propertyValue)) {
            if (isset($propertyValue['__identifier'])) {
                $identifier = $propertyValue['__identifier'];
                $flowObjectType = $propertyValue['__flow_object_type'] ?? $propertyType;
                if (\is_string($identifier) && \is_string($flowObjectType)) {
                    if (\class_exists($flowObjectType) || \interface_exists($flowObjectType)) {
                        $propertyValue = $this->persistenceManager->getObjectByIdentifier($identifier, $flowObjectType);
                    }
                }
            }
        }

        $node->setProperty($propertyName, $propertyValue);

        return Content::text('Property updated');
    }
}
