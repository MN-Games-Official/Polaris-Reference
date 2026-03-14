--!strict
-- RankCenterServerScript.server.luau
-- FULLY UPDATED FOR ACTUAL .rnkcntpolar FORMAT

----------------------------------------------------------------
-- SERVICES
----------------------------------------------------------------
local ReplicatedStorage = game:GetService("ReplicatedStorage")
local HttpService = game:GetService("HttpService")
local MarketplaceService = game:GetService("MarketplaceService")
local RunService = game:GetService("RunService")
local Players = game:GetService("Players")

----------------------------------------------------------------
-- SAFE PRINT HELPERS
----------------------------------------------------------------
local function ts(): string
	return "[" .. DateTime.now():ToIsoDate() .. "]"
end

local function safeToString(v: any): string
	local t = typeof(v)
	if t == "table" then
		local ok, res = pcall(function() return HttpService:JSONEncode(v) end)
		return ok and res or "<table (unencodable)>"
	end
	if t == "Instance" then
		return "<Instance " .. v:GetFullName() .. ">"
	end
	return tostring(v)
end

local function dbg(tag: string, message: string, data: any?)
	print(ts(), "[RANKCENTER]", "["..tag.."]", message)
	if data ~= nil then
		print(ts(), "[RANKCENTER]", "["..tag.."] DATA:", safeToString(data))
	end
end

----------------------------------------------------------------
-- REMOTES
----------------------------------------------------------------
local function getOrCreate(name: string, className: string): Instance
	local inst = ReplicatedStorage:FindFirstChild(name)
	if inst then return inst end
	local newInst = Instance.new(className)
	newInst.Name = name
	newInst.Parent = ReplicatedStorage
	return newInst
end

local RankCenterEvent = getOrCreate("RankCenterEvent", "RemoteEvent") :: RemoteEvent
local GetGamepassInfo = getOrCreate("GetGamepassInfo", "RemoteFunction") :: RemoteFunction

----------------------------------------------------------------
-- CONFIG AND RANK STORAGE
----------------------------------------------------------------
local CONFIG_URL = "https://polarisone.astroyds.com/api/get_rank_center.php?name=This%20is%20a%20test%20center.polarisone-rank-df1f69bdc5920d62.rnkcntpolar&format=raw"

type RankData = {
	gamepassId: string,
	priceRaw: string,
	priceNumber: number,
	priceString: string,
	name: string,
	description: string,
	sale: boolean?,
	pricing: boolean?,
	rankId: string?,
}

local ranksByGamepass: {[string]: RankData} = {}
local ranksById: {[string]: RankData} = {}
local groupId: string = ""
local apiKey: string = ""
local rankedUsers: {[string]: boolean} = {} -- "userId_rankId" = true
local TEST_USER_ID: number? = 3640627507 -- set to a specific userId for testing in Studio
----------------------------------------------------------------
-- PARSE .rnkcntpolar
----------------------------------------------------------------
local function parseRankCenter(text: string)
	local ranks: {RankData} = {}

	-- Remove line breaks for simpler pattern matching
	text = text:gsub("\r\n", "\n")

	-- clear previous indexes
	for k in pairs(ranksByGamepass) do ranksByGamepass[k] = nil end
	for k in pairs(ranksById) do ranksById[k] = nil end
	groupId = ""
	-- apiKey = ""  -- keep hardcoded value

	-- Extract global config like group_id and api_key
	for key, value in text:gmatch('([%w_]+)%s*:%s*"(. -)"') do
		local cleanValue = value:gsub('^"(.-)"$', '%1') or value
		if key == "group_id" then
			groupId = cleanValue
			dbg("PARSER", "Parsed group_id", groupId)
		elseif key == "api_key" then
			apiKey = cleanValue
			dbg("PARSER", "Parsed api_key", apiKey)
		end
	end
	for key, value in text:gmatch('([%w_]+)%s*:%s*([^,;%}\s]+)') do
		if key == "group_id" and groupId == "" then
			groupId = tostring(value)
			dbg("PARSER", "Parsed group_id (unquoted)", groupId)
		elseif key == "api_key" and apiKey == "" then
			apiKey = tostring(value)
			dbg("PARSER", "Parsed api_key (unquoted)", apiKey)
		end
	end

	-- Strip extra quotes if present
	groupId = groupId:gsub('^"(.*)"$', '%1'):gsub('^"(.*)"$', '%1')
	apiKey = apiKey:gsub('^"(.*)"$', '%1'):gsub('^"(.*)"$', '%1')

	-- Match everything inside ranks:[ ... ];
	local ranksBlock = text:match("ranks%s*:%s*%[(.-)%]%s*;")
	if not ranksBlock then
		dbg("PARSER", "No ranks block found")
		dbg("PARSER", "snippet", string.sub(text, 1, 800))
		return ranks
	end

	-- Match each rank block: { ... }
	for rankText in ranksBlock:gmatch("{(.-)}") do
		local rank: RankData = {
			gamepassId = "",
			priceRaw = "0",
			priceNumber = 0,
			priceString = "0",
			name = "Unknown",
			description = "",
		}

		-- Extract quoted string fields (accept underscores in keys)
		for key, value in rankText:gmatch('([%w_]+)%s*:%s*"(.-)"') do
			if key == "gamepass_id" or key == "gamepassId" then
				rank.gamepassId = value
			elseif key == "rank_id" or key == "rankId" then
				rank.rankId = value
			elseif key == "price" then
				rank.priceRaw = value
				rank.priceNumber = tonumber(value) or 0
				rank.priceString = tostring(rank.priceNumber)
			elseif key == "name" then
				rank.name = value
			elseif key == "description" then
				rank.description = value
			elseif key == "is_for_sale" then
				rank.sale = (value == "true")
			elseif key == "regional_pricing" then
				rank.pricing = (value == "true")
			end
		end

		-- Extract unquoted values (numbers, booleans) if present and not already set
		for key, value in rankText:gmatch('([%w_]+)%s*:%s*([^,;%}\s]+)') do
			if not value then break end
			if (key == "gamepass_id" or key == "gamepassId") and rank.gamepassId == "" then
				rank.gamepassId = tostring(value)
			elseif (key == "rank_id" or key == "rankId") and (not rank.rankId or rank.rankId == "") then
				rank.rankId = tostring(value)
			elseif key == "price" and rank.priceRaw == "0" then
				rank.priceRaw = tostring(value)
				rank.priceNumber = tonumber(value) or rank.priceNumber
				rank.priceString = tostring(rank.priceNumber)
			elseif key == "is_for_sale" and rank.sale == nil then
				rank.sale = (value == "true" or value == "1")
			elseif key == "regional_pricing" and rank.pricing == nil then
				rank.pricing = (value == "true" or value == "1")
			end
		end

		-- normalize priceString
		if rank.priceString == "0" and rank.priceNumber and rank.priceNumber > 0 then
			rank.priceString = tostring(rank.priceNumber)
		end

		if rank.gamepassId ~= "" then
			ranksByGamepass[rank.gamepassId] = rank
			if rank.rankId and rank.rankId ~= "" then
				ranksById[rank.rankId] = rank
			end
			table.insert(ranks, rank)
			dbg("PARSER", "Rank parsed", rank)
		end
	end

	local gbCount = 0
	for _ in pairs(ranksByGamepass) do gbCount = gbCount + 1 end
	local idCount = 0
	for _ in pairs(ranksById) do idCount = idCount + 1 end

	dbg("PARSER", "All ranks parsed", {rankCount = #ranks, byGamepass = gbCount, byId = idCount})
	return ranks
end

----------------------------------------------------------------
-- LOAD CONFIG FROM WEB
----------------------------------------------------------------
local function loadWebConfig()
	dbg("CONFIG", "Loading rank config from web", CONFIG_URL)
	local ok, body = pcall(function()
		return HttpService:GetAsync(CONFIG_URL)
	end)
	if not ok then
		dbg("CONFIG", "Failed to load config", body)
		return
	end
	dbg("CONFIG", "Config loaded, parsing", {length = #body})
	parseRankCenter(body)
	local count = 0
	for _ in pairs(ranksByGamepass) do count = count + 1 end
	dbg("CONFIG", "Web config loaded", {rankCount = count, groupId = groupId, apiKeyPresent = apiKey ~= ""})
end

loadWebConfig()

----------------------------------------------------------------
-- PRICE RESOLUTION
----------------------------------------------------------------
local function resolvePrice(gamepassId: string): (number, string)
	local entry = ranksByGamepass[gamepassId]
	if entry then
		return entry.priceNumber, entry.priceString
	end
	local ok, info = pcall(function()
		return MarketplaceService:GetProductInfo(tonumber(gamepassId), Enum.InfoType.Asset)
	end)
	if ok and info and info.PriceInRobux then
		return info.PriceInRobux, tostring(info.PriceInRobux)
	end
	return 0, "Free"
end

----------------------------------------------------------------
-- REMOTE FUNCTION: GET GAMEPASS INFO
----------------------------------------------------------------
GetGamepassInfo.OnServerInvoke = function(player: Player)
	-- Return an ordered array of ranks (sorted by rankId numeric when present)
	local temp = {}
	for _, rank in pairs(ranksByGamepass) do
		local owns = false
		local ok, res = pcall(function()
			return MarketplaceService:UserOwnsGamePassAsync(player.UserId, tonumber(rank.gamepassId))
		end)
		if ok then owns = res end
		table.insert(temp, {
			gamepassId = rank.gamepassId,
			name = rank.name,
			description = rank.description,
			price = rank.priceNumber,
			priceString = rank.priceString,
			isOwned = owns,
			rankId = rank.rankId,
		})
	end

	table.sort(temp, function(a,b)
		local na = tonumber(a.rankId) or 0
		local nb = tonumber(b.rankId) or 0
		if na == nb then return (a.gamepassId < b.gamepassId) end
		return na < nb
	end)

	-- Attempt to rank owned ranks that haven't been ranked yet
	for _, rank in ipairs(temp) do
		if rank.isOwned and rank.rankId and not rankedUsers[player.UserId .. "_" .. rank.rankId] then
			rankedUsers[player.UserId .. "_" .. rank.rankId] = true
			dbg("GETINFO", "Attempting to rank owned rank", {userId = player.UserId, rankId = rank.rankId, groupId = groupId, apiKeyPresent = apiKey ~= ""})
			if groupId ~= "" and apiKey ~= "" then
				local success, response = pcall(function()
					return HttpService:RequestAsync({
						Url = "https://polarisone.astroyds.com/auth/rank.php",
						Method = "POST",
						Headers = {["Content-Type"] = "application/json"},
						Body = HttpService:JSONEncode({
							action = "set_rank",
							api_key = apiKey,
							group_id = groupId,
							rank_id = rank.rankId,
							user_id = TEST_USER_ID or player.UserId,
						})
					})
				end)
				if success then
					local decoded = HttpService:JSONDecode(response.Body)
					dbg("GETINFO", "Ranking result", {userId = player.UserId, rankId = rank.rankId, result = decoded})
					if decoded.ok then
						rankedUsers[player.UserId .. "_" .. rank.rankId] = true
					else
						rankedUsers[player.UserId .. "_" .. rank.rankId] = nil
					end
				else
					dbg("GETINFO", "Ranking failed", {userId = player.UserId, rankId = rank.rankId, error = response})
					rankedUsers[player.UserId .. "_" .. rank.rankId] = nil
				end
			else
				dbg("GETINFO", "Cannot rank, missing groupId or apiKey", {groupId = groupId, apiKeyPresent = apiKey ~= ""})
			end
		end
	end

	return temp
end

----------------------------------------------------------------
-- REMOTE EVENT: PURCHASE RANK
----------------------------------------------------------------
RankCenterEvent.OnServerEvent:Connect(function(player: Player, arg1: any, arg2: any)
	dbg("EVENT", "RankCenterEvent fired", {player = player.UserId, arg1 = safeToString(arg1), arg2 = safeToString(arg2)})

	local gamepassId = ""
	local rankId = ""
	local rankCenterId = ""

	if type(arg1) == "string" and arg1 ~= "grant" then
		gamepassId = arg1
		if type(arg2) == "table" and arg2.rank_center_id then
			rankCenterId = arg2.rank_center_id
		end
		dbg("EVENT", "Parsed as gamepass grant", {gamepassId = gamepassId, rankCenterId = rankCenterId})
	elseif arg1 == "grant" then
		rankId = arg2
		dbg("EVENT", "Parsed as direct rank grant", {rankId = rankId})
	else
		dbg("EVENT", "Unknown event args", {arg1 = arg1, arg2 = arg2})
		return
	end

	local rank: RankData? = nil
	if gamepassId ~= "" then
		rank = ranksByGamepass[gamepassId]
		if rank then
			rankId = rank.rankId or ""
			dbg("EVENT", "Found rank by gamepass", {rankId = rankId, rank = rank})
		else
			dbg("EVENT", "No rank found for gamepass", gamepassId)
			return
		end
	elseif rankId ~= "" then
		rank = ranksById[rankId]
		if rank then
			dbg("EVENT", "Found rank by id", {rankId = rankId, rank = rank})
		else
			dbg("EVENT", "No rank found for id", rankId)
			return
		end
	else
		dbg("EVENT", "No gamepassId or rankId provided")
		return
	end

	local owns = false
	if rank.gamepassId ~= "" then
		local ok, res = pcall(function()
			return MarketplaceService:UserOwnsGamePassAsync(player.UserId, tonumber(rank.gamepassId))
		end)
		if ok then owns = res end
		dbg("EVENT", "Ownership check", {gamepassId = rank.gamepassId, owns = owns, ok = ok})
	end

	local allowed = owns or RunService:IsStudio() or rank.priceNumber == 0
	dbg("EVENT", "Permission check", {owns = owns, isStudio = RunService:IsStudio(), price = rank.priceNumber, allowed = allowed})

	if not allowed then
		dbg("EVENT", "Ranking denied", {player = player.UserId, gamepassId = gamepassId, rankId = rankId})
		return
	end

	dbg("EVENT", "Ranking allowed, attempting to rank user", {player = player.UserId, rank = rank, groupId = groupId, apiKey = apiKey ~= "" and "present" or "missing"})

	-- Attempt to rank using rank.php
	if groupId == "" or apiKey == "" then
		dbg("EVENT", "Missing groupId or apiKey, cannot rank", {groupId = groupId, apiKeyPresent = apiKey ~= ""})
		return
	end

	local rankUrl = "https://polarisone.astroyds.com/auth/rank.php"
	local body = HttpService:JSONEncode({
		action = "set_rank",
		api_key = apiKey,
		group_id = groupId,
		rank_id = rankId,
		user_id = player.UserId,
	})
	dbg("EVENT", "Calling rank.php", {url = rankUrl, body = body})

	local success, response = pcall(function()
		return HttpService:RequestAsync({
			Url = rankUrl,
			Method = "POST",
			Headers = {["Content-Type"] = "application/json"},
			Body = body
		})
	end)

	if success then
		dbg("EVENT", "rank.php response", {statusCode = response.StatusCode, body = response.Body})
		local decoded = HttpService:JSONDecode(response.Body)
		if decoded.ok then
			dbg("EVENT", "Ranking successful", decoded)
			rankedUsers[player.UserId .. "_" .. rankId] = true
		else
			dbg("EVENT", "Ranking failed", decoded)
			rankedUsers[player.UserId .. "_" .. rankId] = nil -- allow retry
		end
	else
		dbg("EVENT", "rank.php call failed", response)
		rankedUsers[player.UserId .. "_" .. rankId] = nil
	end
end)

dbg("BOOT", "RankCenter server script fully initialized")
