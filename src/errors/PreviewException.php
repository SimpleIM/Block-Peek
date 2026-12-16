<?php

namespace simple\blockpeek\errors;

use yii\base\UserException;

/**
 * A problem with an image or block type that the person can fix, such as the
 * wrong file type. Its message is shown in the control panel.
 */
class PreviewException extends UserException
{
}
