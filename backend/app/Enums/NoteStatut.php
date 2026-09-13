<?php

namespace App\Enums;

enum NoteStatut: string
{
    case Validee = 'validee';
    case EnAttente = 'en_attente';
    case Rejetee = 'rejetee';
}
