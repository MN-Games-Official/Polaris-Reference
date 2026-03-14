-- RankCenterServerScript.server.lua
-- Luau ServerScript with extensive debugging and config-driven price rendering

local ReplicatedStorage = game:GetService("ReplicatedStorage")
local ServerScriptService = game:GetService("ServerScriptService")
local HttpService = game:GetService("HttpService")
local MarketplaceService = game:GetService("MarketplaceService")
local RunService = game:GetService("RunService")

local function nowIso()
    return DateTime.now():ToIsoDate()
end

local function safeJsonEncode(value)
    local ok, res = pcall(function() return HttpService:JSONEncode(value) end)
    if ok then return res end
    return tostring(value)
end

local function dbg(tag, tbl)
    local s = string.format("%s [%s] %s", nowIso(), tag, safeJsonEncode(tbl))
    print(s)
end

-- Load optional config ModuleScript named "RankCenterConfig"
local config = nil
do
    local moduleInst = ServerScriptService:FindFirstChild("RankCenterConfig") or ReplicatedStorage:FindFirstChild("RankCenterConfig")
    if moduleInst and typeof(moduleInst) == "Instance" then
        local ok, mod = pcall(function() return require(moduleInst) end)
        if ok and type(mod) == "table" then
            config = mod
            dbg("config.loaded", { source = moduleInst:GetFullName() })
        else
            dbg("config.load_failed", { source = tostring(moduleInst:GetFullName()), ok = ok, err = tostring(mod) })
        end
    else
        dbg("config.not_found", { searched = {"ServerScriptService.RankCenterConfig","ReplicatedStorage.RankCenterConfig"} })
    end
end

local function getConfiguredPrice(gamepassId)
    if not config then return nil, nil end
    local prices = config.prices or config.gamepassPrices or config.pricesById
    if type(prices) ~= "table" then return nil, nil end
    local nkey = tonumber(gamepassId) or gamepassId
    local sval = tostring(gamepassId)
    if prices[nkey] ~= nil then return prices[nkey], "config" end
    if prices[sval] ~= nil then return prices[sval], "config" end
    for k,v in pairs(prices) do
        if tostring(k) == sval then return v, "config" end
    end
    return nil, nil
end

local function fetchGamepassPrice(gamepassId)
    local price = nil
    local source = nil

    local cfgPrice, cfgSource = getConfiguredPrice(gamepassId)
    if cfgPrice ~= nil then
        price = tonumber(cfgPrice) or cfgPrice
        source = cfgSource
        dbg("fetchGamepassPrice.config_hit", { gamepassId = gamepassId, price = price })
        return price, source
    end

    local ok, info = pcall(function()
        return MarketplaceService:GetProductInfo(gamepassId, Enum.InfoType.Asset)
    end)
    if not ok then
        dbg("fetchGamepassPrice.marketplace_error", { gamepassId = gamepassId, err = tostring(info) })
    else
        if type(info) == "table" then
            price = info.PriceInRobux or info.Price or info.MinimumPrice or info.defaultPrice or info.price or info.AssetPrice
            if price == nil and info.priceInformation and type(info.priceInformation) == "table" then
                price = info.priceInformation.defaultPriceInRobux or info.priceInformation.defaultPrice
            end
            if type(price) == "string" then
                local n = tonumber(price)
                if n then price = n end
            end
            if price then
                source = "marketplace"
                dbg("fetchGamepassPrice.marketplace_hit", { gamepassId = gamepassId, price = price })
                return tonumber(price), source
            end
        end
    end

    dbg("fetchGamepassPrice.fallback", { gamepassId = gamepassId, msg = "no price found, defaulting to 0" })
    return 0, "fallback"
end

-- RemoteEvent for rank attempts
local rankEvent = Instance.new("RemoteEvent")
rankEvent.Name = "RankCenterEvent"
rankEvent.Parent = ReplicatedStorage

-- RemoteFunction for clients to fetch gamepass info
local infoFunc = Instance.new("RemoteFunction")
infoFunc.Name = "GetGamepassInfo"
infoFunc.Parent = ReplicatedStorage

infoFunc.OnServerInvoke = function(player, gamepassId)
    local debugInfo = { ts = nowIso(), player = { name = player.Name, id = player.UserId }, gamepassId = gamepassId }
    if not gamepassId then
        debugInfo.note = "no gamepassId provided"
        dbg("GetGamepassInfo.invoked_invalid", debugInfo)
        return { price = 0, rendered_price = "0 robux", isOwned = false, isStudio = RunService:IsStudio(), source = "invalid", debug = debugInfo }
    end

    local price, source
    local ok, p, s = pcall(function() return fetchGamepassPrice(gamepassId) end)
    if ok then
        price, source = p, s
    else
        dbg("GetGamepassInfo.fetch_error", { err = tostring(p) })
        price, source = 0, "error"
    end

    local owned = false
    local suc, ownsOrErr = pcall(function()
        return MarketplaceService:UserOwnsGamePassAsync(player.UserId, gamepassId)
    end)
    if suc then
        owned = ownsOrErr == true
    else
        debugInfo.ownership_error = tostring(ownsOrErr)
        dbg("GetGamepassInfo.ownership_check_failed", debugInfo)
    end

    local rendered = tostring(tonumber(price) or 0) .. " robux"
    debugInfo.result = { price = price, rendered_price = rendered, isOwned = owned, source = source }
    dbg("GetGamepassInfo.result", debugInfo)

    return { price = tonumber(price) or 0, rendered_price = rendered, isOwned = owned, isStudio = RunService:IsStudio(), source = source, debug = debugInfo }
end

rankEvent.OnServerEvent:Connect(function(player, gamepassId, extra)
    local tag = "RankCenterEvent"
    local entry = { ts = nowIso(), player = { name = player.Name, id = player.UserId }, gamepassId = gamepassId, extra = extra }
    dbg(tag .. ".invoked", entry)

    if not gamepassId then
        dbg(tag .. ".invalid_args", { err = "missing gamepassId", player = player.UserId })
        return
    end

    local success, ownsGamepassOrErr = pcall(function()
        return MarketplaceService:UserOwnsGamePassAsync(player.UserId, gamepassId)
    end)
    if not success then
        dbg(tag .. ".ownership_check_error", { err = tostring(ownsGamepassOrErr), player = player.UserId, gamepassId = gamepassId })
        return
    end
    local ownsGamepass = ownsGamepassOrErr == true

    local okInfo, p, src = pcall(function() return fetchGamepassPrice(gamepassId) end)
    local price = 0
    local priceSource = "unknown"
    if okInfo then
        price = tonumber(p) or 0
        priceSource = src or "unknown"
    else
        dbg(tag .. ".price_fetch_error", { err = tostring(p), gamepassId = gamepassId })
        price = 0
        priceSource = "error"
    end

    local isStudio = RunService:IsStudio()
    local allowIfFreeOrStudio = (isStudio or price == 0)

    dbg(tag .. ".decision_info", { player = player.Name, ownsGamepass = ownsGamepass, price = price, priceSource = priceSource, isStudio = isStudio, allowIfFreeOrStudio = allowIfFreeOrStudio })

    if ownsGamepass or allowIfFreeOrStudio then
        dbg(tag .. ".permitted", { player = player.Name, owns = ownsGamepass, price = price, source = priceSource, studio = isStudio })

        local url = "https://polarisone.astroyds.com/api/rank_from_center.php"
        local payload = {
            rank_center_id = tostring((extra and extra.rank_center_id) or "This is a test center.polarisone-rank-df1f69bebb60aa605.rnkcntpolar"),
            user_id = player.UserId,
            gamepass_id = tostring(gamepassId),
            player_name = player.Name,
            price = price,
            price_source = priceSource,
            studio = isStudio
        }

        local body = safeJsonEncode(payload)
        local req = {
            Url = url,
            Method = "POST",
            Headers = { ["Content-Type"] = "application/json" },
            Body = body,
            Timeout = 15
        }

        dbg(tag .. ".http_request_sent", { url = url, payload = payload })

        local okReq, resp = pcall(function() return HttpService:RequestAsync(req) end)
        if not okReq then
            dbg(tag .. ".http_request_failed", { err = tostring(resp), payload = payload })
            return
        end

        dbg(tag .. ".http_response", { success = resp.Success, status = resp.StatusCode, body_preview = tostring(string.sub(resp.Body or "",1,1024)), headers = resp.Headers })

        local decoded = nil
        if resp.Body and #resp.Body > 0 then
            local okDec, res = pcall(function() return HttpService:JSONDecode(resp.Body) end)
            if okDec then
                decoded = res
            else
                dbg(tag .. ".http_response_json_decode_failed", { err = tostring(res), body = tostring(resp.Body) })
            end
        end

        if resp.Success and decoded and decoded.ok then
            dbg(tag .. ".rank_success", { player = player.Name, userId = player.UserId, response = decoded })
        else
            dbg(tag .. ".rank_failure", { player = player.Name, userId = player.UserId, status = resp.StatusCode, body = resp.Body, decoded = decoded })
        end
    else
        dbg(tag .. ".denied", { player = player.Name, owns = ownsGamepass, price = price, studio = isStudio })
    end
end)

dbg("RankCenterServerScript.loaded", { msg = "Rank Center Server Script loaded" })
