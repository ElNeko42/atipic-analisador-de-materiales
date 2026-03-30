<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatTokenUsage extends Model
{
    protected $table = 'chat_tokens_usage';
    protected $primaryKey = 'execution_id';
    public $incrementing = true;
    const UPDATED_AT = null;

    const MAX_TOKENS = 10000000;
    const TOKENS_PER_CREDIT = 10000; // 10,000 tokens = 1 crédito
    const TOTAL_CREDITS = 1000;

    protected $fillable = [
        'execution_id',
        'workflow_id',
        'ref_type',
        'ref_id',
        'status',
        'completion_tokens',
        'prompt_tokens',
    ];

    protected static function booted()
    {
        static::created(function ($tokenUsage) {
            if ($tokenUsage->ref_type === 'import_session') {

                $session = ImportSession::where('session_id', $tokenUsage->ref_id)->first();

                if ($session) {
                    $tokensGastados = $tokenUsage->prompt_tokens + $tokenUsage->completion_tokens;

                    $metadata = $session->metadata ?? [];

                    $metadata['total_tokens_used'] = ($metadata['total_tokens_used'] ?? 0) + $tokensGastados;

                    $metadata['credits_used'] = (int) ceil($metadata['total_tokens_used'] / self::TOKENS_PER_CREDIT);

                    $session->metadata = $metadata;
                    $session->save();
                }
            }
        });
    }

    public static function getUsedCredits()
    {
        $totalTokens = self::sum('prompt_tokens') + self::sum('completion_tokens');

        return (int) ceil($totalTokens / self::TOKENS_PER_CREDIT);
    }

    public static function getAvailableCredits()
    {
        return self::TOTAL_CREDITS - self::getUsedCredits();
    }
}
