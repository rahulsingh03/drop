<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdempotency
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if(!$key || strlen($key) > 64) {
            return response()->json([
                'reason' => 'idempotency_key_required_under_64_chars_length'
            ], 400);
        }

        $redisKey = "idem:{$request->user()->id}:{$key}";
        $hash     = hash('sha256', $request->method().$request->path().$request->getContent());

        $claimed = Redis::set($redisKey, json_encode(['status' => 'pending', 'hash' => $hash]), 'EX', 30, 'NX');

        if( !$claimed ){
            $stored = json_decode(Redis::get($redisKey));
            // re-used same key for different feat./drop
            if($stored && $stored->hash != $hash){
                return response()->json([
                    'reason' => 'idempotency_key_reused'
                ], 422);
            }
            // 409 req conflict on pending state
            if(( $stored && $stored->status === 'pending') || !$stored ){
                return response()->json([
                    'reason' => 'still_pending'
                ], 409);
            }

            //return stored response by reading from redis
            return response($stored->body, $stored->status)
                ->header('Content-Type', 'application/json')
                ->header('Idempotent-replayed', 'true');
        }

        try{
            $response = $next($request);
        } catch (\Throwable $e){
            Redis::del($redisKey);
            throw $e;
        }

        if($response->getStatusCode() >= 500){
            Redis::del($redisKey);
        } else{
            Redis::set($redisKey, json_encode([
                'status' => $response->getStatusCode(),
                'body' => $response->getContent(),
                'hash' => $hash
            ]), 'EX', 86400);
        }

        return $response;
    }
}