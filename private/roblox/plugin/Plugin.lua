-- Plugin.lua
-- AI Coding Assistant Plugin for Roblox Studio
-- Provides inline-style code completions using Featherless.ai

local Plugin = plugin
local HttpService = game:GetService("HttpService")
local RunService = game:GetService("RunService")
local UserInputService = game:GetService("UserInputService")

-- Configuration
local API_URL = "https://polarisone.astroyds.com/api/ai_completion.php"
local MAX_TOKENS = 100

-- Create Toolbar
local toolbar = Plugin:CreateToolbar("AI Assistant")
local button = toolbar:CreateButton("AI Complete", "Trigger AI code completion", "rbxassetid://6031075938")
button.ClickableWhenViewportHidden = true

-- Create Plugin Action for hotkey
local completeAction = Plugin:CreatePluginAction("AIComplete", "AI Code Completion", "Generate code completion at cursor", "rbxassetid://6031075938", true)
completeAction.Triggered:Connect(function()
    triggerCompletion()
end)

-- Completion UI (small floating window)
local completionGui = Instance.new("ScreenGui")
completionGui.Name = "AICompletionGUI"
completionGui.ResetOnSpawn = false
completionGui.DisplayOrder = 200

local completionFrame = Instance.new("Frame")
completionFrame.Size = UDim2.new(0, 400, 0, 150)
completionFrame.Position = UDim2.new(0.7, 0, 0.8, 0)  -- Bottom right
completionFrame.BackgroundColor3 = Color3.fromRGB(30, 30, 40)
completionFrame.BorderSizePixel = 1
completionFrame.BorderColor3 = Color3.fromRGB(100, 100, 120)
completionFrame.Visible = false
completionFrame.Parent = completionGui

local compGradient = Instance.new("UIGradient")
compGradient.Color = ColorSequence.new{
    ColorSequenceKeypoint.new(0, Color3.fromRGB(30, 30, 40)),
    ColorSequenceKeypoint.new(1, Color3.fromRGB(20, 20, 30))
}
compGradient.Parent = completionFrame

local compCorner = Instance.new("UICorner")
compCorner.CornerRadius = UDim.new(0, 8)
compCorner.Parent = completionFrame

local compTitle = Instance.new("TextLabel")
compTitle.Text = "AI Completion (Press Tab to Accept)"
compTitle.Size = UDim2.new(1, 0, 0, 30)
compTitle.BackgroundColor3 = Color3.fromRGB(50, 50, 70)
compTitle.TextColor3 = Color3.fromRGB(255, 255, 255)
compTitle.Font = Enum.Font.GothamBold
compTitle.TextSize = 14
compTitle.Parent = completionFrame

local compText = Instance.new("TextBox")
compText.PlaceholderText = "Generating..."
compText.Size = UDim2.new(1, -20, 1, -60)
compText.Position = UDim2.new(0, 10, 0, 40)
compText.BackgroundColor3 = Color3.fromRGB(40, 40, 50)
compText.TextColor3 = Color3.fromRGB(255, 255, 255)
compText.Font = Enum.Font.Code
compText.TextSize = 12
compText.TextWrapped = true
compText.MultiLine = true
compText.ClearTextOnFocus = false
compText.Parent = completionFrame

local acceptButton = Instance.new("TextButton")
acceptButton.Text = "Accept (Tab)"
acceptButton.Size = UDim2.new(0, 100, 0, 30)
acceptButton.Position = UDim2.new(0.5, -50, 1, -35)
acceptButton.BackgroundColor3 = Color3.fromRGB(0, 150, 255)
acceptButton.TextColor3 = Color3.fromRGB(255, 255, 255)
acceptButton.Font = Enum.Font.Gotham
acceptButton.TextSize = 12
acceptButton.Parent = completionFrame

local accCorner = Instance.new("UICorner")
accCorner.CornerRadius = UDim.new(0, 6)
accCorner.Parent = acceptButton

-- Variables
local currentCompletion = ""
local activeScript = nil
local selection = nil

-- Functions
local function getSelectedScript()
    local studio = game:GetService("StudioService")
    activeScript = studio.ActiveScript
    if activeScript and activeScript:IsA("LuaSourceContainer") then
        local editor = game:GetService("ScriptEditorService")
        selection = editor:GetSelection(activeScript)
        return activeScript, selection
    end
    return nil, nil
end

local function getContext()
    local script, sel = getSelectedScript()
    if script and sel then
        local source = script.Source
        local lines = string.split(source, "\n")
        local pos = 0
        for i = 1, sel.StartLine - 1 do
            pos = pos + #lines[i] + 1  -- +1 for \n
        end
        pos = pos + sel.StartCharacter - 1
        local context = source:sub(1, pos)
        return context
    end
    return ""
end

local function insertCompletion()
    if activeScript and selection and currentCompletion ~= "" then
        local source = activeScript.Source
        local lines = string.split(source, "\n")
        local pos = 0
        for i = 1, selection.StartLine - 1 do
            pos = pos + #lines[i] + 1
        end
        pos = pos + selection.StartCharacter - 1
        local before = source:sub(1, pos)
        local after = source:sub(pos + 1)
        activeScript.Source = before .. currentCompletion .. after
        completionFrame.Visible = false
        currentCompletion = ""
    end
end

local function triggerCompletion()
    local context = getContext()
    if context == "" then
        warn("No context available for completion.")
        return
    end

    compText.Text = "Generating..."
    completionFrame.Visible = true
    completionGui.Parent = game:GetService("CoreGui")

    local success, response = pcall(function()
        return HttpService:RequestAsync({
            Url = API_URL,
            Method = "POST",
            Headers = {["Content-Type"] = "application/json"},
            Body = HttpService:JSONEncode({
                prompt = context,
                max_tokens = MAX_TOKENS
            })
        })
    end)

    if success and response.StatusCode == 200 then
        local data = HttpService:JSONDecode(response.Body)
        if data.completion then
            currentCompletion = data.completion
            compText.Text = currentCompletion
        else
            compText.Text = "Error: " .. (data.error or "Unknown")
            currentCompletion = ""
        end
    else
        compText.Text = "Request failed: " .. (response and response.Body or "Network error")
        currentCompletion = ""
    end
end

-- Event connections
acceptButton.MouseButton1Click:Connect(insertCompletion)

UserInputService.InputBegan:Connect(function(input, gameProcessed)
    if gameProcessed then return end
    if input.KeyCode == Enum.KeyCode.Tab and completionFrame.Visible then
        insertCompletion()
    elseif input.KeyCode == Enum.KeyCode.Escape and completionFrame.Visible then
        completionFrame.Visible = false
    end
end)

button.Click:Connect(triggerCompletion)

-- Hide on plugin deactivate
Plugin.Deactivation:Connect(function()
    completionFrame.Visible = false
end)