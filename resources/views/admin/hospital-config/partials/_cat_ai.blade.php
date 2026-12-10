<div class="hc-cat-panel" id="cat-ai" data-category="ai">
    <form class="hc-cat-form" action="{{ route('hospital-config.update-category', 'ai') }}" method="POST">
        @csrf
        @method('PUT')

        @php
            $llmConfig = is_string($config->llm_config) ? json_decode($config->llm_config, true) : (is_array($config->llm_config) ? $config->llm_config : []);
            $activeProvider = $llmConfig['active_provider'] ?? 'gemini';
            $providers = $llmConfig['providers'] ?? [];
            $ragSettings = $llmConfig['rag_settings'] ?? [];
        @endphp

        <div class="hc-cat-banner" id="llm-settings">
            <div>
                <h4><i class="mdi mdi-robot-outline mr-2"></i>AI &amp; LLM Gateway</h4>
                <small class="text-muted">Active AI provider, encrypted API keys, clinical summary &amp; voice dictation, RAG tuning, and system prompts</small>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge {{ ($llmConfig['enabled'] ?? true) ? 'badge-success' : 'badge-secondary' }} px-3 py-2">
                    {{ ($llmConfig['enabled'] ?? true) ? 'Gateway Active' : 'Gateway Disabled' }}
                </span>
                <span class="hc-dirty-pill"><i class="mdi mdi-circle-medium"></i> Unsaved changes</span>
            </div>
        </div>

        <!-- Card 1: Master Gateway & Provider API Keys -->
        <div class="hc-card" data-keywords="llm provider gemini anthropic claude openai gpt ollama huggingface api key model">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-key-variant mr-2"></i>Gateway &amp; Provider API Keys</h5>
            </div>
            <div class="hc-card-body">
                <div class="row mb-3">
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="active llm provider gemini claude openai ollama">
                        <label class="form-label font-weight-bold text-secondary">Active LLM Provider</label>
                        <select class="form-control" name="llm_config[active_provider]">
                            <option value="gemini" {{ $activeProvider == 'gemini' ? 'selected' : '' }}>Google Gemini (Recommended)</option>
                            <option value="anthropic" {{ $activeProvider == 'anthropic' ? 'selected' : '' }}>Anthropic Claude</option>
                            <option value="openai" {{ $activeProvider == 'openai' ? 'selected' : '' }}>OpenAI GPT</option>
                            <option value="ollama" {{ $activeProvider == 'ollama' ? 'selected' : '' }}>Ollama (Local / Offline)</option>
                            <option value="huggingface" {{ $activeProvider == 'huggingface' ? 'selected' : '' }}>Hugging Face</option>
                        </select>
                        <small class="text-muted d-block mt-1">Used for all AI features across the system.</small>
                    </div>
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="enable ai assistant globally master switch">
                        <div class="feature-toggle-row">
                            <div>
                                <label class="mb-0 font-weight-bold" for="llmEnabledSwitch" style="cursor:pointer;">Enable AI Assistant globally</label>
                                <small class="text-muted d-block">Master switch. If disabled, all AI features below are hidden.</small>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" id="llmEnabledSwitch" name="llm_config[enabled]" value="1" {{ ($llmConfig['enabled'] ?? true) ? 'checked' : '' }}>
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <hr class="my-3">
                <div class="row">
                    <!-- Gemini -->
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="google gemini api key model">
                        <label class="form-label font-weight-bold">Google Gemini API Key</label>
                        <input type="password" class="form-control mb-2" name="llm_config[providers][gemini][api_key]"
                               value="" placeholder="{{ !empty($providers['gemini']['api_key']) ? '******** (Key stored. Leave blank to keep)' : 'Enter API Key...' }}">
                        <select class="form-control form-control-sm" name="llm_config[providers][gemini][default_model]">
                            @if(!empty($providerModels['gemini']))
                                @foreach($providerModels['gemini'] as $model)
                                    <option value="{{ $model['id'] }}" {{ ($providers['gemini']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                @endforeach
                            @else
                                <option value="gemini-1.5-pro" {{ ($providers['gemini']['default_model'] ?? '') == 'gemini-1.5-pro' ? 'selected' : '' }}>Gemini 1.5 Pro</option>
                                <option value="gemini-2.5-pro" {{ ($providers['gemini']['default_model'] ?? '') == 'gemini-2.5-pro' ? 'selected' : '' }}>Gemini 2.5 Pro</option>
                                <option value="gemini-2.0-flash" {{ ($providers['gemini']['default_model'] ?? '') == 'gemini-2.0-flash' ? 'selected' : '' }}>Gemini 2.0 Flash</option>
                            @endif
                        </select>
                        <small class="text-muted d-block mt-1">Requires an active Google AI Studio account.</small>
                    </div>

                    <!-- Anthropic -->
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="anthropic claude api key model">
                        <label class="form-label font-weight-bold">Anthropic API Key</label>
                        <input type="password" class="form-control mb-2" name="llm_config[providers][anthropic][api_key]"
                               value="" placeholder="{{ !empty($providers['anthropic']['api_key']) ? '******** (Key stored. Leave blank to keep)' : 'sk-ant-...' }}">
                        <select class="form-control form-control-sm" name="llm_config[providers][anthropic][default_model]">
                            @if(!empty($providerModels['anthropic']))
                                @foreach($providerModels['anthropic'] as $model)
                                    <option value="{{ $model['id'] }}" {{ ($providers['anthropic']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                @endforeach
                            @else
                                <option value="claude-3-5-sonnet-20240620" {{ ($providers['anthropic']['default_model'] ?? '') == 'claude-3-5-sonnet-20240620' ? 'selected' : '' }}>Claude 3.5 Sonnet</option>
                                <option value="claude-3-opus-20240229" {{ ($providers['anthropic']['default_model'] ?? '') == 'claude-3-opus-20240229' ? 'selected' : '' }}>Claude 3 Opus</option>
                            @endif
                        </select>
                        <small class="text-muted d-block mt-1">Requires Anthropic Console access.</small>
                    </div>

                    <!-- OpenAI -->
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="openai gpt api key model">
                        <label class="form-label font-weight-bold">OpenAI API Key</label>
                        <input type="password" class="form-control mb-2" name="llm_config[providers][openai][api_key]"
                               value="" placeholder="{{ !empty($providers['openai']['api_key']) ? '******** (Key stored. Leave blank to keep)' : 'sk-proj-...' }}">
                        <select class="form-control form-control-sm" name="llm_config[providers][openai][default_model]">
                            @if(!empty($providerModels['openai']))
                                @foreach($providerModels['openai'] as $model)
                                    <option value="{{ $model['id'] }}" {{ ($providers['openai']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                @endforeach
                            @else
                                <option value="gpt-4o" {{ ($providers['openai']['default_model'] ?? '') == 'gpt-4o' ? 'selected' : '' }}>GPT-4o</option>
                                <option value="gpt-4-turbo" {{ ($providers['openai']['default_model'] ?? '') == 'gpt-4-turbo' ? 'selected' : '' }}>GPT-4 Turbo</option>
                            @endif
                        </select>
                        <small class="text-muted d-block mt-1">Requires OpenAI API subscription.</small>
                    </div>

                    <!-- Ollama -->
                    <div class="col-md-6 mb-3 hc-searchable-row" data-keywords="ollama local offline base url model">
                        <label class="form-label font-weight-bold">Ollama Base URL (Local)</label>
                        <input type="text" class="form-control mb-2" name="llm_config[providers][ollama][base_url]"
                               value="{{ $providers['ollama']['base_url'] ?? 'http://127.0.0.1:11434/api' }}" placeholder="http://localhost:11434/api">
                        <select class="form-control form-control-sm" name="llm_config[providers][ollama][default_model]">
                            @if(!empty($providerModels['ollama']))
                                @foreach($providerModels['ollama'] as $model)
                                    <option value="{{ $model['id'] }}" {{ ($providers['ollama']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                @endforeach
                            @else
                                <option value="llama3" {{ ($providers['ollama']['default_model'] ?? '') == 'llama3' ? 'selected' : '' }}>Llama 3</option>
                                <option value="mistral" {{ ($providers['ollama']['default_model'] ?? '') == 'mistral' ? 'selected' : '' }}>Mistral</option>
                            @endif
                        </select>
                        <small class="text-muted d-block mt-1">URL to your local Ollama instance (no API key required).</small>
                    </div>

                    <!-- Hugging Face -->
                    <div class="col-md-6 mb-0 hc-searchable-row" data-keywords="huggingface api key model">
                        <label class="form-label font-weight-bold">Hugging Face API Key</label>
                        <input type="password" class="form-control mb-2" name="llm_config[providers][huggingface][api_key]"
                               value="" placeholder="{{ !empty($providers['huggingface']['api_key']) ? '******** (Key stored. Leave blank to keep)' : 'hf_...' }}">
                        <select class="form-control form-control-sm" name="llm_config[providers][huggingface][default_model]">
                            @if(!empty($providerModels['huggingface']))
                                @foreach($providerModels['huggingface'] as $model)
                                    <option value="{{ $model['id'] }}" {{ ($providers['huggingface']['default_model'] ?? '') == $model['id'] ? 'selected' : '' }}>{{ $model['name'] }}</option>
                                @endforeach
                            @else
                                <option value="mistralai/Mistral-7B-Instruct-v0.3" {{ ($providers['huggingface']['default_model'] ?? '') == 'mistralai/Mistral-7B-Instruct-v0.3' ? 'selected' : '' }}>Mistral-7B-Instruct-v0.3</option>
                                <option value="meta-llama/Meta-Llama-3-8B-Instruct" {{ ($providers['huggingface']['default_model'] ?? '') == 'meta-llama/Meta-Llama-3-8B-Instruct' ? 'selected' : '' }}>Meta-Llama-3-8B-Instruct</option>
                            @endif
                        </select>
                        <small class="text-muted d-block mt-1">Requires a Hugging Face Hub inference token.</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: Patient Summary & AI Toolbar Settings -->
        <div class="hc-card" data-keywords="patient summary ai wand dictation polish note auto open voice speech narration">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-magic-staff mr-2"></i>Patient Summary &amp; Clinical AI Controls</h5>
            </div>
            <div class="hc-card-body">
                <div class="row mb-3">
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="data scope limiter months">
                        <label class="form-label font-weight-bold">Data Scope Limiter (Months)</label>
                        <input type="number" class="form-control" name="llm_config[summary_scope_months]"
                               value="{{ $llmConfig['summary_scope_months'] ?? 3 }}" min="1" max="12">
                        <small class="text-muted d-block mt-1">Months of history for RAG context (Max 12).</small>
                    </div>
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="data entry limit max entries">
                        <label class="form-label font-weight-bold">Data Entry Limit</label>
                        <input type="number" class="form-control" name="llm_config[summary_scope_max_entries]"
                               value="{{ $llmConfig['summary_scope_max_entries'] ?? 50 }}" min="10" max="100">
                        <small class="text-muted d-block mt-1">Max entries per clinical type.</small>
                    </div>
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="voice narration speed">
                        <label class="form-label font-weight-bold">Voice Narration Speed</label>
                        <select class="form-control" name="llm_config[summary_voice_rate]">
                            <option value="0.8" {{ ($llmConfig['summary_voice_rate'] ?? 1.0) == 0.8 ? 'selected' : '' }}>0.8x</option>
                            <option value="1.0" {{ ($llmConfig['summary_voice_rate'] ?? 1.0) == 1.0 ? 'selected' : '' }}>1.0x (Normal)</option>
                            <option value="1.2" {{ ($llmConfig['summary_voice_rate'] ?? 1.0) == 1.2 ? 'selected' : '' }}>1.2x</option>
                            <option value="1.5" {{ ($llmConfig['summary_voice_rate'] ?? 1.0) == 1.5 ? 'selected' : '' }}>1.5x</option>
                        </select>
                    </div>
                </div>

                <div class="row">
                    @foreach([
                        ['wandEnabledSwitch', 'llm_config[wand_enabled]', 'Enable Floating AI Wand', 'Shows the magic wand button on the bottom right of workbenches for quick patient summaries.', 'wand_enabled'],
                        ['dictationEnabledSwitch', 'llm_config[dictation_enabled]', 'Enable Speech Dictation Button', 'Allows doctors to use voice-to-text natively inside clinical notes and forms.', 'dictation_enabled'],
                        ['summaryBtnEnabledSwitch', 'llm_config[summary_button_enabled]', 'Enable AI Summary Button (Widget)', 'Shows the "AI Summary" button inline inside the dictation toolbar.', 'summary_button_enabled'],
                        ['polishNoteEnabledSwitch', 'llm_config[polish_note_enabled]', 'Enable Note Polishing', 'Enables the "Magic Wand" offline NLP formatting tool in the dictation toolbar.', 'polish_note_enabled'],
                        ['summaryAutoOpenSwitch', 'llm_config[summary_auto_open]', 'Auto-Open Patient Summary', 'Automatically opens the AI Patient Briefing overlay when a consultation begins.', 'summary_auto_open'],
                        ['voiceEnabledSwitch', 'llm_config[summary_voice_enabled]', 'Enable Web Speech Narration', 'Allows the browser to read the clinical summary aloud using Text-to-Speech.', 'summary_voice_enabled'],
                    ] as [$switchId, $fieldName, $label, $desc, $cfgKey])
                        <div class="col-md-6 hc-searchable-row" data-keywords="{{ strtolower($label) }}">
                            <div class="feature-toggle-row">
                                <div>
                                    <label class="mb-0 font-weight-bold" for="{{ $switchId }}" style="cursor:pointer;">{{ $label }}</label>
                                    <small class="text-muted d-block">{{ $desc }}</small>
                                </div>
                                <label class="toggle-switch">
                                    <input type="checkbox" id="{{ $switchId }}" name="{{ $fieldName }}" value="1" {{ ($llmConfig[$cfgKey] ?? true) ? 'checked' : '' }}>
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Card 3: RAG Settings -->
        <div class="hc-card" data-keywords="rag retrieval chunk size overlap top k similarity threshold cache ttl">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-database-search mr-2"></i>RAG (Retrieval-Augmented Generation) Settings</h5>
            </div>
            <div class="hc-card-body">
                <div class="row">
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="chunk size tokens">
                        <label class="form-label font-weight-bold">Chunk Size (Tokens)</label>
                        <input type="number" class="form-control" name="llm_config[rag_settings][chunk_size]"
                               value="{{ $ragSettings['chunk_size'] ?? 512 }}" min="128" max="2048">
                        <small class="text-muted d-block mt-1">Tokens per chunk.</small>
                    </div>
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="chunk overlap">
                        <label class="form-label font-weight-bold">Chunk Overlap</label>
                        <input type="number" class="form-control" name="llm_config[rag_settings][chunk_overlap]"
                               value="{{ $ragSettings['chunk_overlap'] ?? 50 }}" min="0" max="200">
                        <small class="text-muted d-block mt-1">Overlap between chunks.</small>
                    </div>
                    <div class="col-md-4 mb-3 hc-searchable-row" data-keywords="top k results">
                        <label class="form-label font-weight-bold">Top K Results</label>
                        <input type="number" class="form-control" name="llm_config[rag_settings][top_k_results]"
                               value="{{ $ragSettings['top_k_results'] ?? 10 }}" min="1" max="50">
                        <small class="text-muted d-block mt-1">Max context chunks to retrieve.</small>
                    </div>
                    <div class="col-md-6 mb-0 hc-searchable-row" data-keywords="similarity threshold">
                        <label class="form-label font-weight-bold">Similarity Threshold</label>
                        <input type="number" step="0.05" class="form-control" name="llm_config[rag_settings][similarity_threshold]"
                               value="{{ $ragSettings['similarity_threshold'] ?? 0.7 }}" min="0.1" max="1.0">
                        <small class="text-muted d-block mt-1">Minimum score for inclusion (0.0 to 1.0).</small>
                    </div>
                    <div class="col-md-6 mb-0 hc-searchable-row" data-keywords="cache ttl hours embeddings">
                        <label class="form-label font-weight-bold">Cache TTL (Hours)</label>
                        <input type="number" class="form-control" name="llm_config[rag_settings][cache_ttl_hours]"
                               value="{{ $ragSettings['cache_ttl_hours'] ?? 24 }}" min="1" max="168">
                        <small class="text-muted d-block mt-1">Time-to-live for cached vector embeddings.</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 4: System Prompts -->
        <div class="hc-card" data-keywords="system prompts patient summary polish note clinical scribe taxonomy translation">
            <div class="hc-card-header">
                <h5><i class="mdi mdi-text-box-edit-outline mr-2"></i>System Prompts</h5>
            </div>
            <div class="hc-card-body">
                <div class="mb-3 hc-searchable-row" data-keywords="patient summary prompt">
                    <label class="form-label font-weight-bold">Patient Summary Prompt</label>
                    <textarea class="form-control" name="llm_config[system_prompts][patient_summary]" rows="4" placeholder="System instructions for generating patient summaries...">{{ $llmConfig['system_prompts']['patient_summary'] ?? config('llm.prompts.patient_summary') }}</textarea>
                    <small class="text-muted d-block mt-1">Instructs the LLM on how to analyze RAG context and format the patient's clinical summary.</small>
                </div>
                <div class="mb-3 hc-searchable-row" data-keywords="note polishing system prompt">
                    <label class="form-label font-weight-bold">Note Polishing System Prompt</label>
                    <textarea class="form-control" name="llm_config[system_prompts][polish_note]" rows="6" placeholder="System instructions for clinical note polishing...">{{ $llmConfig['system_prompts']['polish_note'] ?? config('llm.prompts.polish_note') }}</textarea>
                    <small class="text-muted d-block mt-1">Instructs the LLM on how to polish and format clinical dictations without losing clinical context.</small>
                </div>
                <div class="mb-3 hc-searchable-row" data-keywords="clinical scribe studio system prompt">
                    <label class="form-label font-weight-bold">Clinical Scribe Studio System Prompt</label>
                    <textarea class="form-control" name="llm_config[system_prompts][clinical_scribe]" rows="8" placeholder="System instructions for ambient clinical scribe...">{{ $llmConfig['system_prompts']['clinical_scribe'] ?? config('llm.prompts.clinical_scribe') }}</textarea>
                    <small class="text-muted d-block mt-1">Instructs the LLM on parsing ambient audio dictations and extracting catalog-grounded orders.</small>
                </div>
                <div class="mb-0 hc-searchable-row" data-keywords="taxonomy translation system prompt soap pomr sbar">
                    <label class="form-label font-weight-bold">Taxonomy Translation System Prompt</label>
                    <textarea class="form-control" name="llm_config[system_prompts][convert_taxonomy]" rows="5" placeholder="System instructions for lossless note format translation...">{{ $llmConfig['system_prompts']['convert_taxonomy'] ?? config('llm.prompts.convert_taxonomy') }}</textarea>
                    <small class="text-muted d-block mt-1">Lossless translation between clinical note taxonomies (SOAP, Traditional Nigerian Clerking, POMR, Focus DAR, SBAR, SOAPIE).</small>
                </div>
            </div>
        </div>

        <div class="hc-save-bar">
            <span class="text-muted small"><i class="mdi mdi-shield-check-outline mr-1"></i>Saves only <strong>AI &amp; LLM Gateway</strong> settings</span>
            <button type="submit" class="btn hc-save-btn">
                <i class="mdi mdi-content-save mr-1"></i> Save AI &amp; LLM Gateway
            </button>
        </div>
    </form>
</div>
