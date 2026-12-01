<?php

return [
    'host' => 'db',
    'banco' => 'sistema_catalogo',
    'usuario' => 'catalogo_app',
    'senha' => (string) getenv('CATALOGO_DB_PASSWORD'),
];
