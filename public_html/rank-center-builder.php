<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
// rank-center-builder.php - PHP version with authentication and automatic API key retrieval
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
// Check login
if (empty($_SESSION['user_id'])) {
    $redirect = isset($_SERVER['REQUEST_URI']) ? urlencode($_SERVER['REQUEST_URI']) : '';
    header('Location: /auth/login.php?redirect=' . $redirect);
    exit;
}
// Get user details
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/crypto.php';
$user = current_user();
if (!$user) {
    header('Location: /auth/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}
// Get user's Roblox API key
$robloxKey = get_roblox_key($pdo, $user['id']);

// Get user's Polaris API key (if they have one)
$polarisKey = null;
$stmt = $pdo->prepare("SELECT encrypted_key FROM api_keys WHERE user_id = :uid AND revoked = 0 LIMIT 1");
$stmt->execute([':uid' => $user['id']]);
$row = $stmt->fetch();
if ($row && !empty($row['encrypted_key'])) {
    try {
        $polarisKey = decrypt_data($row['encrypted_key']);
    } catch (Throwable $e) {
        $polarisKey = null;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rank Center Builder</title>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        .header {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .header h1 {
            margin: 0;
            font-size: 2.5em;
            text-shadow: 0 2px 4px rgba(0,0,0,0.3);
        }
        .user-info {
            background: rgba(255,255,255,0.1);
            padding: 15px;
            border-radius: 10px;
            margin-top: 20px;
            text-align: center;
        }
        .user-info strong {
            color: #fff;
        }
        .section {
            padding: 30px;
            border-bottom: 1px solid #eee;
        }
        .section:last-child { border-bottom: none; }
        .form-group {
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .form-group label {
            font-weight: bold;
            min-width: 120px;
        }
        .form-group input {
            flex: 1;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
        }
        .form-group input:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        .btn {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        .btn:active {
            transform: translateY(0);
        }
        .btn-secondary {
            background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
        }
        .btn-secondary:hover {
            background: linear-gradient(135deg, #5a6268 0%, #343a40 100%);
        }
        .ranks-container {
            display: flex;
            gap: 30px;
            margin-top: 30px;
        }
        .rank-list {
            flex: 1;
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            min-height: 400px;
            box-shadow: inset 0 2px 4px rgba(0,0,0,0.1);
        }
        .rank-list h3 {
            margin-top: 0;
            color: #495057;
            border-bottom: 2px solid #4facfe;
            padding-bottom: 10px;
        }
        .rank-item {
            background: white;
            padding: 15px;
            margin-bottom: 10px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            cursor: move;
            transition: transform 0.2s, box-shadow 0.2s;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .rank-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .rank-item.dragging {
            opacity: 0.5;
            transform: rotate(5deg);
        }
        .rank-icon {
            width: 20px;
            height: 20px;
            background: #4facfe;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 12px;
        }
        .selected-rank {
            background: white;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border-left: 5px solid #4facfe;
        }
        .selected-rank h4 {
            margin-top: 0;
            color: #495057;
        }
        .selected-rank input,
        .selected-rank textarea,
        .selected-rank select {
            width: 100%;
            padding: 10px;
            margin-bottom: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        .selected-rank input[type="file"] {
            padding: 5px;
        }
        .checkbox-group {
            display: flex;
            gap: 20px;
            margin-bottom: 10px;
        }
        .checkbox-group label {
            display: flex;
            align-items: center;
            gap: 5px;
            font-weight: normal;
        }
        .remove-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }
        .remove-btn:hover {
            background: #c82333;
        }
        #lua-container {
            background: #f8f9fa;
            padding: 30px;
            border-radius: 10px;
            margin-top: 30px;
        }
        #lua-container h2 {
            color: #495057;
            border-bottom: 2px solid #4facfe;
            padding-bottom: 10px;
        }
        #lua-local, #lua-server {
            background: #2d3748;
            color: #e2e8f0;
            padding: 20px;
            border-radius: 8px;
            font-family: 'Courier New', monospace;
            white-space: pre-wrap;
            overflow-x: auto;
            margin-top: 15px;
        }
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        @media (max-width: 768px) {
            .ranks-container {
                flex-direction: column;
            }
            .form-group {
                flex-direction: column;
                align-items: stretch;
            }
            .form-group label {
                min-width: auto;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎮 Rank Center Builder</h1>
            <p>Create amazing rank centers for your Roblox games</p>
            <div class="user-info">
                Signed in as <strong><?php echo htmlspecialchars($user['email']); ?></strong>
                <?php if ($robloxKey): ?>
                    <span style="color: #4CAF50;">✓</span> Roblox API Key configured
                <?php else: ?>
                    <span style="color: #ff9800;">⚠</span> <a href="/dashboard.php" style="color: #fff; text-decoration: underline;">Setup Roblox API Key</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="section">
            <div class="form-group">
                <label for="place_id">Place ID:</label>
                <input type="text" id="place_id" placeholder="Enter your Roblox place ID">
                <button class="btn" onclick="getUniverseId()">Get Universe ID</button>
            </div>
            <div id="universe-info"></div>
        </div>

        <div class="section">
            <div class="form-group">
                <label for="group_id">Group ID:</label>
                <input type="text" id="group_id" placeholder="Enter your Roblox group ID">
                <button class="btn" onclick="getGroupRanks()">Load Group Ranks</button>
            </div>
        </div>

        <div class="section">
            <div class="form-group">
                <label for="name">Rank Center Name:</label>
                <input type="text" id="name" placeholder="Enter a name for your rank center">
            </div>
        </div>

        <div class="ranks-container">
            <div class="rank-list" id="available-ranks">
                <h3>📋 Available Ranks</h3>
                <p>Load group ranks to see available options</p>
            </div>
            <div class="rank-list" id="selected-ranks">
                <h3>✅ Selected Ranks</h3>
                <p>Drag ranks here to add them to your center</p>
            </div>
        </div>

        <div class="section">
            <button class="btn" style="width: 100%; font-size: 18px;" onclick="saveRankCenter()">🚀 Create Rank Center</button>
            <div style="text-align: center; margin-top: 10px;">
                <a href="/dashboard.php" class="btn btn-secondary">← Back to Dashboard</a>
            </div>
        </div>

        <div id="lua-container" style="display:none;">
            <h2>📜 Generated Lua Scripts</h2>
            <p>Copy these scripts into your Roblox game:</p>
            <h3>LocalScript (StarterGui)</h3>
            <div id="lua-local"></div>
            <h3>ServerScript (ServerScriptService)</h3>
            <div id="lua-server"></div>
        </div>
    </div>

    <script>
        let universeId = null;
        let groupId = null;
        let availableRanks = [];
        let selectedRanks = [];
        let sortableSelected;

        // User API keys from PHP
        const userRobloxKey = <?php echo $robloxKey ? json_encode($robloxKey) : 'null'; ?>;
        const userPolarisKey = <?php echo $polarisKey ? json_encode($polarisKey) : 'null'; ?>;

        function showAlert(message, type = 'success') {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type}`;
            alertDiv.textContent = message;
            document.querySelector('.container').insertBefore(alertDiv, document.querySelector('.section'));
            setTimeout(() => alertDiv.remove(), 5000);
        }

        function getUniverseId() {
            const placeId = document.getElementById('place_id').value;
            if (!placeId) {
                showAlert('Please enter a place ID', 'error');
                return;
            }

            fetch(`/api/get_universe_id.php?placeIds=${placeId}`)
                .then(r => r.json())
                .then(data => {
                    // Support both the old multiget response (array) and the new single-universe response (object)
                    if (Array.isArray(data) && data.length > 0 && data[0].universeId) {
                        universeId = data[0].universeId;
                        const gameName = data[0].name || 'Unknown';
                        document.getElementById('universe-info').innerHTML = `
                            <div class="alert alert-success">
                                ✅ Universe ID: <strong>${universeId}</strong><br>
                                Game: ${gameName}
                            </div>
                        `;
                    } else if (data && data.universeId) {
                        universeId = data.universeId;
                        document.getElementById('universe-info').innerHTML = `
                            <div class="alert alert-success">
                                ✅ Universe ID: <strong>${universeId}</strong>
                            </div>
                        `;
                    } else {
                        showAlert('Failed to get universe ID', 'error');
                    }
                })
                .catch(() => showAlert('Error fetching universe ID', 'error'));
        }

        function getGroupRanks() {
            groupId = document.getElementById('group_id').value;
            if (!groupId) {
                showAlert('Please enter a group ID', 'error');
                return;
            }

            if (!userRobloxKey) {
                showAlert('You need to set up a Roblox API key first. Go to your dashboard.', 'error');
                return;
            }

            fetch(`/api/get_group_ranks.php?group_id=${groupId}`)
                .then(r => r.json())
                .then(ranks => {
                    availableRanks = ranks;
                    renderAvailableRanks();
                    showAlert(`Loaded ${ranks.length} ranks from group`);
                })
                .catch(() => showAlert('Error loading group ranks', 'error'));
        }

        function renderAvailableRanks() {
            const container = document.getElementById('available-ranks');
            container.innerHTML = '<h3>📋 Available Ranks</h3>';
            availableRanks.forEach((rank, index) => {
                const div = document.createElement('div');
                div.className = 'rank-item';
                div.draggable = true;
                div.innerHTML = `
                    <div class="rank-icon">${rank.rank}</div>
                    <div>
                        <strong>${rank.name}</strong><br>
                        <small>Rank ID: ${rank.rank}</small>
                    </div>
                `;
                div.ondragstart = e => {
                    e.dataTransfer.setData('text', JSON.stringify(rank));
                    div.classList.add('dragging');
                };
                div.ondragend = () => div.classList.remove('dragging');
                container.appendChild(div);
            });
        }

        function renderSelectedRanks() {
            const container = document.getElementById('selected-ranks');
            container.innerHTML = '<h3>✅ Selected Ranks</h3>';
            if (selectedRanks.length === 0) {
                container.innerHTML += '<p>Drag ranks here to add them to your center</p>';
                return;
            }

            selectedRanks.forEach((rank, index) => {
                const div = document.createElement('div');
                div.className = 'selected-rank';
                div.innerHTML = `
                    <h4>${rank.name} (Rank ID: ${rank.rank})</h4>
                    <input type="text" placeholder="Gamepass Name" value="${rank.name}" onchange="updateRank(${index}, 'name', this.value)">
                    <textarea placeholder="Description" rows="2" onchange="updateRank(${index}, 'description', this.value)"></textarea>
                    <input type="number" placeholder="Price" min="0" value="100" onchange="updateRank(${index}, 'price', parseInt(this.value))">
                    <div class="checkbox-group">
                        <label><input type="checkbox" checked onchange="updateRank(${index}, 'is_for_sale', this.checked)"> For Sale</label>
                        <label><input type="checkbox" onchange="updateRank(${index}, 'regional_pricing', this.checked)"> Regional Pricing</label>
                    </div>
                    <input type="file" accept="image/*" onchange="updateRank(${index}, 'image', this.files[0])">
                    <button class="remove-btn" onclick="removeRank(${index})">Remove</button>
                `;
                container.appendChild(div);
            });

            // Initialize sortable if not already
            if (sortableSelected) sortableSelected.destroy();
            sortableSelected = Sortable.create(container, {
                handle: '.selected-rank',
                animation: 150,
                onEnd: function(evt) {
                    const item = selectedRanks.splice(evt.oldIndex, 1)[0];
                    selectedRanks.splice(evt.newIndex, 0, item);
                }
            });
        }

        function updateRank(index, key, value) {
            selectedRanks[index][key] = value;
        }

        function removeRank(index) {
            selectedRanks.splice(index, 1);
            renderSelectedRanks();
        }

        // Drag and drop functionality
        document.getElementById('selected-ranks').addEventListener('dragover', e => {
            e.preventDefault();
            e.currentTarget.style.background = '#e3f2fd';
        });

        document.getElementById('selected-ranks').addEventListener('dragleave', e => {
            e.currentTarget.style.background = '';
        });

        document.getElementById('selected-ranks').addEventListener('drop', e => {
            e.preventDefault();
            e.currentTarget.style.background = '';
            try {
                const rank = JSON.parse(e.dataTransfer.getData('text'));
                if (!selectedRanks.find(r => r.rank === rank.rank)) {
                    selectedRanks.push(rank);
                    renderSelectedRanks();
                    showAlert(`Added ${rank.name} to selected ranks`);
                } else {
                    showAlert('Rank already selected', 'error');
                }
            } catch (err) {
                showAlert('Error adding rank', 'error');
            }
        });

        function saveRankCenter() {
            const name = document.getElementById('name').value;
            if (!name || !universeId || !groupId || selectedRanks.length === 0) {
                showAlert('Please fill all required fields and select at least one rank', 'error');
                return;
            }

            if (!userRobloxKey) {
                showAlert('You need to set up a Roblox API key first. Go to your dashboard.', 'error');
                return;
            }

            if (!userPolarisKey) {
                showAlert('You need to generate a Polaris API key first. Go to your dashboard.', 'error');
                return;
            }

            const formData = new FormData();
            formData.append('name', name);
            formData.append('group_id', groupId);
            formData.append('universe_id', universeId);
            formData.append('api_key', userPolarisKey);
            formData.append('ranks', JSON.stringify(selectedRanks));

            selectedRanks.forEach((rank, index) => {
                if (rank.image) {
                    formData.append(`image_${index}`, rank.image);
                }
            });

            showAlert('Creating rank center... Please wait.');

            fetch('/api/create_rank_center.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    showAlert(`Rank center "${name}" created successfully!`);
                    generateLua(data.id);
                } else {
                    showAlert('Error: ' + data.error, 'error');
                }
            })
            .catch(() => showAlert('Network error', 'error'));
        }

        function generateLua(rankCenterId) {
            const localScript = `-- LocalScript in StarterGui
local player = game.Players.LocalPlayer
local gui = Instance.new("ScreenGui")
gui.Name = "RankCenterGUI"
gui.ResetOnSpawn = false
gui.Parent = player.PlayerGui

local mainFrame = Instance.new("Frame")
mainFrame.Name = "MainFrame"
mainFrame.Size = UDim2.new(0, 500, 0, 400)
mainFrame.Position = UDim2.new(0.5, -250, 0.5, -200)
mainFrame.BackgroundColor3 = Color3.fromRGB(45, 55, 65)
mainFrame.BorderSizePixel = 0
mainFrame.Parent = gui

local uiCorner = Instance.new("UICorner")
uiCorner.CornerRadius = UDim.new(0, 10)
uiCorner.Parent = mainFrame

local title = Instance.new("TextLabel")
title.Name = "Title"
title.Text = "🎮 Rank Center"
title.Size = UDim2.new(1, 0, 0, 60)
title.BackgroundColor3 = Color3.fromRGB(79, 172, 254)
title.TextColor3 = Color3.new(1, 1, 1)
title.Font = Enum.Font.GothamBold
title.TextSize = 24
title.Parent = mainFrame

local titleCorner = Instance.new("UICorner")
titleCorner.CornerRadius = UDim.new(0, 10)
titleCorner.Parent = title

local scrollFrame = Instance.new("ScrollingFrame")
scrollFrame.Name = "ScrollFrame"
scrollFrame.Size = UDim2.new(1, -20, 1, -80)
scrollFrame.Position = UDim2.new(0, 10, 0, 70)
scrollFrame.BackgroundTransparency = 1
scrollFrame.CanvasSize = UDim2.new(0, 0, 0, ${selectedRanks.length * 120})
scrollFrame.ScrollBarThickness = 6
scrollFrame.Parent = mainFrame

local uiListLayout = Instance.new("UIListLayout")
uiListLayout.Padding = UDim.new(0, 10)
uiListLayout.Parent = scrollFrame

${selectedRanks.map((rank, i) => `
local rankFrame${i} = Instance.new("Frame")
rankFrame${i}.Name = "RankFrame${i}"
rankFrame${i}.Size = UDim2.new(1, -20, 0, 100)
rankFrame${i}.BackgroundColor3 = Color3.fromRGB(60, 70, 80)
rankFrame${i}.BorderSizePixel = 0
rankFrame${i}.Parent = scrollFrame

local rankCorner${i} = Instance.new("UICorner")
rankCorner${i}.CornerRadius = UDim.new(0, 8)
rankCorner${i}.Parent = rankFrame${i}

local rankName${i} = Instance.new("TextLabel")
rankName${i}.Name = "RankName"
rankName${i}.Text = "${rank.name}"
rankName${i}.Size = UDim2.new(1, -120, 0, 30)
rankName${i}.Position = UDim2.new(0, 10, 0, 10)
rankName${i}.BackgroundTransparency = 1
rankName${i}.TextColor3 = Color3.new(1, 1, 1)
rankName${i}.Font = Enum.Font.GothamBold
rankName${i}.TextSize = 18
rankName${i}.TextXAlignment = Enum.TextXAlignment.Left
rankName${i}.Parent = rankFrame${i}

local rankDesc${i} = Instance.new("TextLabel")
rankDesc${i}.Name = "RankDesc"
rankDesc${i}.Text = "${rank.description || 'No description'}"
rankDesc${i}.Size = UDim2.new(1, -120, 0, 30)
rankDesc${i}.Position = UDim2.new(0, 10, 0, 40)
rankDesc${i}.BackgroundTransparency = 1
rankDesc${i}.TextColor3 = Color3.fromRGB(200, 200, 200)
rankDesc${i}.Font = Enum.Font.Gotham
rankDesc${i}.TextSize = 14
rankDesc${i}.TextXAlignment = Enum.TextXAlignment.Left
rankDesc${i}.Parent = rankFrame${i}

local buyButton${i} = Instance.new("TextButton")
buyButton${i}.Name = "BuyButton"
buyButton${i}.Text = "Buy for ${rank.price} Robux"
buyButton${i}.Size = UDim2.new(0, 100, 0, 80)
buyButton${i}.Position = UDim2.new(1, -110, 0, 10)
buyButton${i}.BackgroundColor3 = Color3.fromRGB(79, 172, 254)
buyButton${i}.TextColor3 = Color3.new(1, 1, 1)
buyButton${i}.Font = Enum.Font.GothamBold
buyButton${i}.TextSize = 16
buyButton${i}.Parent = rankFrame${i}

local buttonCorner${i} = Instance.new("UICorner")
buttonCorner${i}.CornerRadius = UDim.new(0, 8)
buttonCorner${i}.Parent = buyButton${i}

buyButton${i}.MouseButton1Click:Connect(function()
    game.ReplicatedStorage.RankCenterEvent:FireServer(${rank.gamepass_id || 0})
end)`).join('\n')}

-- Close button
local closeButton = Instance.new("TextButton")
closeButton.Name = "CloseButton"
closeButton.Text = "✕"
closeButton.Size = UDim2.new(0, 30, 0, 30)
closeButton.Position = UDim2.new(1, -35, 0, 5)
closeButton.BackgroundColor3 = Color3.fromRGB(220, 53, 69)
closeButton.TextColor3 = Color3.new(1, 1, 1)
closeButton.Font = Enum.Font.GothamBold
closeButton.TextSize = 18
closeButton.Parent = mainFrame

local closeCorner = Instance.new("UICorner")
closeCorner.CornerRadius = UDim.new(0, 15)
closeCorner.Parent = closeButton

closeButton.MouseButton1Click:Connect(function()
    gui:Destroy()
end)

-- Make GUI draggable
local dragging = false
local dragInput
local dragStart
local startPos

local function updateInput(input)
    local delta = input.Position - dragStart
    mainFrame.Position = UDim2.new(startPos.X.Scale, startPos.X.Offset + delta.X, startPos.Y.Scale, startPos.Y.Offset + delta.Y)
end

title.InputBegan:Connect(function(input)
    if input.UserInputType == Enum.UserInputType.MouseButton1 or input.UserInputType == Enum.UserInputType.Touch then
        dragging = true
        dragStart = input.Position
        startPos = mainFrame.Position

        input.Changed:Connect(function()
            if input.UserInputState == Enum.UserInputState.End then
                dragging = false
            end
        end)
    end
end)

title.InputChanged:Connect(function(input)
    if input.UserInputType == Enum.UserInputType.MouseMovement or input.UserInputType == Enum.UserInputType.Touch then
        dragInput = input
    end
end)

game:GetService("UserInputService").InputChanged:Connect(function(input)
    if input == dragInput and dragging then
        updateInput(input)
    end
end)
`;

            const serverScript = `-- ServerScript in ServerScriptService
local ReplicatedStorage = game:GetService("ReplicatedStorage")
local HttpService = game:GetService("HttpService")
local MarketplaceService = game:GetService("MarketplaceService")

local rankEvent = Instance.new("RemoteEvent")
rankEvent.Name = "RankCenterEvent"
rankEvent.Parent = ReplicatedStorage

rankEvent.OnServerEvent:Connect(function(player, gamepassId)
    print(player.Name .. " attempting to rank with gamepass " .. gamepassId)

    local success, ownsGamepass = pcall(function()
        return MarketplaceService:UserOwnsGamePassAsync(player.UserId, gamepassId)
    end)

    if not success then
        warn("Error checking gamepass ownership: " .. ownsGamepass)
        return
    end

    if ownsGamepass then
        print(player.Name .. " owns gamepass, ranking...")

        local url = "https://polarisone.astroyds.com/api/rank_from_center.php"
        local data = {
            rank_center_id = "${rankCenterId}",
            user_id = player.UserId,
            gamepass_id = gamepassId
        }

        local success2, response = pcall(function()
            return HttpService:PostAsync(url, HttpService:JSONEncode(data), Enum.HttpContentType.ApplicationJson)
        end)

        if success2 then
            local success3, result = pcall(function()
                return HttpService:JSONDecode(response)
            end)

            if success3 and result.ok then
                print("Successfully ranked " .. player.Name)
                -- You can add additional logic here, like giving tools, changing teams, etc.
            else
                warn("Failed to rank " .. player.Name .. ": " .. (result.message or "Unknown error"))
            end
        else
            warn("HTTP request failed: " .. response)
        end
    else
        warn(player.Name .. " does not own gamepass " .. gamepassId)
    end
end)

print("Rank Center Server Script loaded")
`;

            document.getElementById('lua-local').textContent = localScript;
            document.getElementById('lua-server').textContent = serverScript;
            document.getElementById('lua-container').style.display = 'block';

            // Scroll to Lua section
            document.getElementById('lua-container').scrollIntoView({ behavior: 'smooth' });
        }

        // Check API keys on page load
        window.addEventListener('load', function() {
            if (!userRobloxKey) {
                showAlert('You need to set up a Roblox API key to use this feature. Please go to your dashboard and add one.', 'warning');
            }
            if (!userPolarisKey) {
                showAlert('You need to generate a Polaris API key to use this feature. Please go to your dashboard and create one.', 'warning');
            }
        });
    </script>
</body>
</html>