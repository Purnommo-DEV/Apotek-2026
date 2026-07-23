<?php

namespace App\Enums;

enum SimulationRecommendationVerdict: string
{
    case Recommended = 'recommended';
    case ManagementReview = 'management_review';
    case NotRecommended = 'not_recommended';
}
