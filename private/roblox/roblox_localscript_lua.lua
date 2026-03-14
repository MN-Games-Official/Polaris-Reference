local player = game.Players.LocalPlayer
local ReplicatedStorage = game:GetService("ReplicatedStorage")
local RankCenterEvent = ReplicatedStorage:WaitForChild("RankCenterEvent")
local GetGamepassInfo = ReplicatedStorage:WaitForChild("GetGamepassInfo")
local TweenService = game:GetService("TweenService")
local MarketplaceService = game:GetService("MarketplaceService")
local RunService = game:GetService("RunService")

-- Create GUI
local gui = Instance.new("ScreenGui")
gui.Name = "RankCenterGUI"
gui.ResetOnSpawn = false
gui.DisplayOrder = 50
gui.Parent = player:WaitForChild("PlayerGui")

-- Main full-screen frame
local mainFrame = Instance.new("Frame")
mainFrame.Name = "MainFrame"
mainFrame.AnchorPoint = Vector2.new(0.5, 0.5)
mainFrame.Position = UDim2.new(0.5, 0, 0.5, 0)
mainFrame.Size = UDim2.new(0, 900, 0, 640)
mainFrame.BackgroundColor3 = Color3.fromRGB(18, 24, 32)
mainFrame.BorderSizePixel = 0
mainFrame.Parent = gui

local uiCorner = Instance.new("UICorner")
uiCorner.CornerRadius = UDim.new(0, 0)
uiCorner.Parent = mainFrame

-- Title bar
local titleBar = Instance.new("Frame")
titleBar.Name = "TitleBar"
titleBar.Size = UDim2.new(1, 0, 0, 64)
titleBar.BackgroundColor3 = Color3.fromRGB(12, 102, 172)
titleBar.BorderSizePixel = 0
titleBar.Parent = mainFrame

local title = Instance.new("TextLabel")
title.Name = "Title"
title.Text = "🎮 Rank Center"
title.Size = UDim2.new(1, -120, 1, 0)
title.Position = UDim2.new(0, 28, 0, 0)
title.BackgroundTransparency = 1
title.TextColor3 = Color3.fromRGB(242, 246, 250)
title.Font = Enum.Font.GothamBold
title.TextSize = 28
title.TextXAlignment = Enum.TextXAlignment.Left
title.Parent = titleBar

-- Close button
local closeButton = Instance.new("ImageButton")
closeButton.Name = "CloseButton"
closeButton.Size = UDim2.new(0, 42, 0, 42)
closeButton.Position = UDim2.new(1, -66, 0, 11)
closeButton.BackgroundColor3 = Color3.fromRGB(34, 40, 48)
closeButton.Image = "rbxassetid://3926307971"
closeButton.ScaleType = Enum.ScaleType.Fit
closeButton.Parent = titleBar

local closeCorner = Instance.new("UICorner")
closeCorner.CornerRadius = UDim.new(0, 12)
closeCorner.Parent = closeButton

closeButton.MouseButton1Click:Connect(function()
    gui:Destroy()
end)

-- Scrolling container
local scrollFrame = Instance.new("ScrollingFrame")
scrollFrame.Name = "ScrollFrame"
scrollFrame.Size = UDim2.new(1, -40, 1, -96)
scrollFrame.Position = UDim2.new(0, 20, 0, 76)
scrollFrame.BackgroundTransparency = 1
scrollFrame.CanvasSize = UDim2.new(0, 0, 0, 0)
scrollFrame.ScrollBarThickness = 10
scrollFrame.AutomaticCanvasSize = Enum.AutomaticSize.None
scrollFrame.Parent = mainFrame

local uiListLayout = Instance.new("UIListLayout")
uiListLayout.Padding = UDim.new(0, 16)
uiListLayout.SortOrder = Enum.SortOrder.LayoutOrder
uiListLayout.Parent = scrollFrame
uiListLayout.HorizontalAlignment = Enum.HorizontalAlignment.Center

local uiPadding = Instance.new("UIPadding")
uiPadding.PaddingTop = UDim.new(0, 10)
uiPadding.PaddingBottom = UDim.new(0, 10)
uiPadding.PaddingLeft = UDim.new(0, 10)
uiPadding.PaddingRight = UDim.new(0, 10)
uiPadding.Parent = scrollFrame

-- Function to create rank entries
local entryIndex = 0
local function updateCanvas()
    scrollFrame.CanvasSize = UDim2.new(0, 0, 0, uiListLayout.AbsoluteContentSize.Y + 20)
end

uiListLayout:GetPropertyChangedSignal("AbsoluteContentSize"):Connect(updateCanvas)

local function makeTextLabel(parent, props)
    local lbl = Instance.new("TextLabel")
    for k,v in pairs(props) do
        lbl[k] = v
    end
    lbl.Parent = parent
    return lbl
end

local function createRankEntry(rank)
    entryIndex = entryIndex + 1
    local frame = Instance.new("Frame")
    frame.Size = UDim2.new(1, -40, 0, 110)
    frame.BackgroundColor3 = Color3.fromRGB(23, 28, 34)
    frame.BorderSizePixel = 0
    frame.LayoutOrder = entryIndex
    frame.AnchorPoint = Vector2.new(0.5, 0)
    frame.Position = UDim2.new(0.5, 0, 0, 0)
    frame.Parent = scrollFrame

    local corner = Instance.new("UICorner")
    corner.CornerRadius = UDim.new(0, 12)
    corner.Parent = frame

    local left = Instance.new("Frame")
    left.Size = UDim2.new(0, 80, 1, -20)
    left.Position = UDim2.new(0, 12, 0, 10)
    left.BackgroundTransparency = 1
    left.Parent = frame

    local icon = Instance.new("ImageLabel")
    icon.Size = UDim2.new(1, 0, 1, 0)
    icon.Image = "rbxassetid://6031075938"
    icon.BackgroundTransparency = 1
    icon.Parent = left

    local mid = Instance.new("Frame")
    mid.Size = UDim2.new(0.65, -20, 1, -20)
    mid.Position = UDim2.new(0, 110, 0, 10)
    mid.BackgroundTransparency = 1
    mid.Parent = frame

    local nameLabel = makeTextLabel(mid, {
        Text = rank.name or "Unknown",
        Size = UDim2.new(1, 0, 0, 32),
        Position = UDim2.new(0, 0, 0, 0),
        BackgroundTransparency = 1,
        TextColor3 = Color3.fromRGB(245, 246, 248),
        Font = Enum.Font.GothamBold,
        TextSize = 20,
        TextXAlignment = Enum.TextXAlignment.Left,
    })

    local descLabel = makeTextLabel(mid, {
        Text = rank.description or "",
        Size = UDim2.new(1, 0, 0, 48),
        Position = UDim2.new(0, 0, 0, 36),
        BackgroundTransparency = 1,
        TextColor3 = Color3.fromRGB(170, 180, 190),
        Font = Enum.Font.Gotham,
        TextSize = 15,
        TextXAlignment = Enum.TextXAlignment.Left,
        TextWrapped = true,
    })

    local right = Instance.new("Frame")
    right.Size = UDim2.new(0, 180, 1, -20)
    right.Position = UDim2.new(1, -200, 0, 10)
    right.BackgroundTransparency = 1
    right.AnchorPoint = Vector2.new(1, 0)
    right.Parent = frame

    local priceBadge = Instance.new("TextLabel")
    priceBadge.Size = UDim2.new(1, -0, 0, 32)
    priceBadge.Position = UDim2.new(0, 0, 0, 6)
    priceBadge.BackgroundColor3 = Color3.fromRGB(30, 40, 55)
    priceBadge.TextColor3 = Color3.fromRGB(220, 220, 220)
    priceBadge.Font = Enum.Font.GothamSemibold
    priceBadge.TextSize = 16
    priceBadge.Text = (rank.priceString and (rank.priceString .. " Robux")) or ((rank.priceNumber and tostring(rank.priceNumber) .. " Robux") or "Free")
    priceBadge.Parent = right
    local pbCorner = Instance.new("UICorner") pbCorner.CornerRadius = UDim.new(0,8) pbCorner.Parent = priceBadge

    local buyButton = Instance.new("TextButton")
    buyButton.Size = UDim2.new(1, 0, 0, 40)
    buyButton.Position = UDim2.new(0, 0, 0, 44)
    buyButton.BackgroundColor3 = Color3.fromRGB(10, 140, 220)
    buyButton.TextColor3 = Color3.fromRGB(255,255,255)
    buyButton.Font = Enum.Font.GothamBold
    buyButton.TextSize = 16
    buyButton.Text = RunService:IsStudio() and "Studio: Grant" or "Buy"
    buyButton.Parent = right
    local bbCorner = Instance.new("UICorner") bbCorner.CornerRadius = UDim.new(0,10) bbCorner.Parent = buyButton

    -- hover effect
    buyButton.MouseEnter:Connect(function()
        TweenService:Create(buyButton, TweenInfo.new(0.18, Enum.EasingStyle.Quad), {BackgroundColor3 = Color3.fromRGB(8,120,190)}):Play()
    end)
    buyButton.MouseLeave:Connect(function()
        TweenService:Create(buyButton, TweenInfo.new(0.18, Enum.EasingStyle.Quad), {BackgroundColor3 = Color3.fromRGB(10,140,220)}):Play()
    end)

    -- entry fade-in
    frame.BackgroundTransparency = 1
    nameLabel.TextTransparency = 1
    descLabel.TextTransparency = 1
    priceBadge.TextTransparency = 1
    buyButton.TextTransparency = 1
    TweenService:Create(frame, TweenInfo.new(0.45, Enum.EasingStyle.Quint), {BackgroundTransparency = 0}):Play()
    TweenService:Create(nameLabel, TweenInfo.new(0.45, Enum.EasingStyle.Quint), {TextTransparency = 0}):Play()
    TweenService:Create(descLabel, TweenInfo.new(0.45, Enum.EasingStyle.Quint), {TextTransparency = 0}):Play()
    TweenService:Create(priceBadge, TweenInfo.new(0.45, Enum.EasingStyle.Quint), {TextTransparency = 0}):Play()
    TweenService:Create(buyButton, TweenInfo.new(0.45, Enum.EasingStyle.Quint), {TextTransparency = 0}):Play()

    -- click behavior: studio quick-grant or real purchase
    buyButton.MouseButton1Click:Connect(function()
        if RunService:IsStudio() then
            buyButton.Text = "Granting..."
            buyButton.Active = false
            pcall(function()
                if rank.gamepassId and tostring(rank.gamepassId) ~= "" then
                    RankCenterEvent:FireServer(rank.gamepassId, { rank_center_id = rank.rank_center_id })
                else
                    RankCenterEvent:FireServer("grant", rank.rankId)
                end
            end)
            TweenService:Create(buyButton, TweenInfo.new(0.3), {BackgroundColor3 = Color3.fromRGB(18, 160, 100)}):Play()
            buyButton.Text = "Granted"
            wait(1.2)
            buyButton.Text = RunService:IsStudio() and "Studio: Grant" or "Buy"
            buyButton.Active = true
        else
            -- prompt purchase
            local ok, err = pcall(function()
                if rank.gamepassId then
                    MarketplaceService:PromptGamePassPurchase(player, tonumber(rank.gamepassId))
                else
                    -- fallback to server grant event
                    RankCenterEvent:FireServer("grant", rank.rankId)
                end
            end)
            if not ok then
                warn("PromptGamePassPurchase failed:", err)
            end
        end
    end)
end

-- Fetch ranks from server
local success, ranks = pcall(function()
    return GetGamepassInfo:InvokeServer()
end)

if success and ranks then
    for _, rank in ipairs(ranks) do
        createRankEntry(rank)
    end
end
