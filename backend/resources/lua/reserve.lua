local stocksKey   = KEYS[1] --drop:{1}:stock
local buyersKey   = KEYS[2] --drop:{1}:buyers
local reserveKey  = KEYS[3]
local expiriesKey = KEYS[4]
local outboxKey   = KEYS[5]

local userId        = ARGV[1]
local perUserLimit  = ARGV[2]
local reservationId = ARGV[3]
local ttlSeconds    = ARGV[4]
local graceSeconds  = ARGV[5] --for sweeper job, a grace is added to reservation expiry
local dropId        = ARGV[6]

local stock = tonumber(redis.call("GET", stocksKey))

if redis.call('EXISTS', reserveKey) == 1 then return -3 end   -- reservation ID already used

if not stock then
    return -2 --no stock key: fail closed, dont sell blind
end

local held = tonumber(redis.call("HGET", buyersKey, userId) or '0')

if held >= tonumber(perUserLimit) then
    return -1 --user limit reached
end

if stock <= 0 then
    return 0
end

redis.call("DECR", stocksKey) --take one unit
redis.call("HINCRBY", buyersKey, userId, 1) -- record deducted against this user

local now = tonumber(redis.call("TIME")[1])
local expiresAt = now + tonumber(ttlSeconds)

redis.call("HSET", reserveKey, 'user_id', userId, 'status', 'active', 'expires_at', expiresAt)
redis.call("EXPIRE", reserveKey, tonumber(ttlSeconds) + tonumber(graceSeconds))
redis.call("ZADD", expiriesKey, expiresAt, reservationId)

--outbox event
redis.call('XADD', outboxKey, '*', 
    'reservation_id', reservationId,
    'user_id', userId,
    'drop_id', dropId,
    'expires_at', expiresAt
)

return 1