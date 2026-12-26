<?php

return [
    'url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'),
    'model' => env('OLLAMA_MODEL', 'qwen2.5:7b'),
    'timeout' => (int) env('OLLAMA_TIMEOUT', 180),
    'connect_timeout' => (int) env('OLLAMA_CONNECT_TIMEOUT', 15),
    'num_predict' => (int) env('OLLAMA_NUM_PREDICT', 2800),
    'num_predict_retry' => (int) env('OLLAMA_NUM_PREDICT_RETRY', 4000),
];
