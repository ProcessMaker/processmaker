<?php

namespace ProcessMaker\Exception;

use Exception;

class MissingBpmnDiagramException extends Exception
{
    protected $message = 'No BPMNDiagram node found in the BPMN file.';
}
