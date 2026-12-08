@include('errors.layout', [
    'code' => 403,
    'heading' => 'Access denied',
    'message' => 'You do not have permission to open this page.',
])
