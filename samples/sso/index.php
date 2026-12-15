<?php

declare(strict_types=1);

// Bare "/" has no DirectoryIndex; send browsers to the RP start entry.
header('Cache-Control: no-store');
header('Location: /start.php', true, 302);
exit;
