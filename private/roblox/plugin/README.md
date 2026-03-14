# AI Coding Assistant Plugin for Roblox Studio

This plugin provides AI-powered inline-style code completions using Featherless.ai.

## Features
- Trigger completions with toolbar button or hotkey (default: none set, assign in Studio)
- Small floating UI shows completion suggestions
- Accept with Tab key or button click
- Inserts directly into the active script at cursor
- Uses script context for relevant completions

## Installation
1. Load `Plugin.lua` as a plugin in Roblox Studio.
2. Assign a hotkey to the "AI Code Completion" action in Studio's Plugin menu.
3. Ensure the PHP API is running.

## Usage
- Place cursor in a script where you want completion.
- Trigger via button or hotkey.
- Review the suggestion in the popup.
- Press Tab or click "Accept" to insert.
- Press Escape to dismiss.

## API
Calls the PHP backend for completions using the specified model.