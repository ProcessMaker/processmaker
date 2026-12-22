<?php

return [
    /*
    |--------------------------------------------------------------------------
    | High School Feature Flag
    |--------------------------------------------------------------------------
    |
    | This option controls whether the high school feature is enabled or not.
    | When enabled, the system will allow high school transcript processing
    | and related functionality.
    |
    */
    'enable_high_school_feature' => env('ENABLE_HIGH_SCHOOL_FEATURE', false),

    /*
    |--------------------------------------------------------------------------
    | Military Feature Flag
    |--------------------------------------------------------------------------
    |
    | This option controls whether the military feature is enabled or not.
    | When enabled, the system will allow military transcript processing
    | and related functionality.
    |
    */
    'enable_military_feature' => env('ENABLE_MILITARY_FEATURE', false),
    'enable_level_revision' => env('ENABLE_LEVEL_REVISION', false),

    'enable_jst_uploads' => env('ENABLE_JST_UPLOADS', true),
    'enable_cpl_uploads' => env('ENABLE_CPL_UPLOADS', true),

    /*
    |--------------------------------------------------------------------------
    | Integration with Banner Feature Flag
    |--------------------------------------------------------------------------
    |
    | This option controls whether the integration with Banner is enabled or not.
    | When enabled, the system will allow integration with Banner for transcript processing
    | and related functionality.
    |
    */
    'banner_integration_enabled' => env('BANNER_INTEGRATION_ENABLED', 'disabled'),

    /*
    |--------------------------------------------------------------------------
    | Academic season create (admin UI)
    |--------------------------------------------------------------------------
    |
    | When set to "disabled", the Academic Seasons admin screen hides creation
    | of new rows (+ Academic Season). Edit and active/inactive remain available.
    |
    */
    'academic_season_add' => env('ACADEMIC_SEASON_ADD', 'disabled'),

    /*
    |--------------------------------------------------------------------------
    | PDF Show Unevaluated Courses Flag
    |--------------------------------------------------------------------------
    |
    | This option controls whether unevaluated courses are shown in the PDF.
    | When enabled, the system will display unevaluated courses in the generated PDF.
    |
    */
    'pdf_show_unevaluated_courses' => env('PDF_SHOW_UNEVALUATED_COURSES', true),

    /*
    |--------------------------------------------------------------------------
    | Prospect Client Mode
    |--------------------------------------------------------------------------
    |
    | When PROSPECT_CLIENT is true, the Upload Transcript screen will show
    | only the College option pre-selected and the type selector disabled.
    |
    */
    'enable_prospect_client' => env('ENABLE_PROSPECT_CLIENT', false),

    /*
    |--------------------------------------------------------------------------
    | Prospect integration type (e.g. basic_integrated)
    |--------------------------------------------------------------------------
    |
    | Read by Configure script via API when PROSPECT_TYPE is not in the script
    | executor environment (ProcessMaker script runners often lack Laravel .env).
    |
    */
    'prospect_type' => env('PROSPECT_TYPE', 'basic_integrated'),


    /*
    |--------------------------------------------------------------------------
    | Military Transcript Processing Level
    |--------------------------------------------------------------------------
    |
    | This option controls the military transcript processing level.
    |
    | The value determines how military transcripts are processed:
    | - "COURSES": Matching and equivalencies are processed at the complete
    |   course level. Each course is treated as a single unit with aggregated
    |   credits from all subject areas.
    | - "SUBJECT_AREAS": Matching and equivalencies are processed at the individual
    |   subject area level. Each subject area within a course is processed
    |   separately.
    |
    | Valid values: "COURSES" | "SUBJECT_AREAS"
    | Default: "COURSES"
    |
    | Note: This value can be overridden by the TCE_MILITARY_TRANSCRIPT_LEVEL
    | environment variable stored in the EnvironmentVariable model.
    |
    */
    'military_transcript_level' => env('MILITARY_TRANSCRIPT_LEVEL', 'COURSES'),
    'script_executor_package_version' => env('SCRIPT_EXECUTOR_PACKAGE_VERSION', 'dev-release/v1.2.0'),
    /*
    |--------------------------------------------------------------------------
    | Package Update Queue Configuration
    |--------------------------------------------------------------------------
    |
    | When updating via the web endpoint, jobs are dispatched to update queue
    | worker and scheduler pods.
    |
    */
    'update_delay_seconds' => env('PACKAGE_PLG_UPDATE_DELAY_SECONDS', 30),
    'update_endpoint_secret' => env('PACKAGE_PLG_UPDATE_ENDPOINT_SECRET', ''),

    'tce_model_region' => env('TCE_MODEL_REGION', 'us-east-1'),
    'tce_model_function_name' => env('TCE_MODEL_FUNCTION_NAME', 'tceRunModelOnPMDoc'),
    'tce_model_access_key_id' => env('TCE_MODEL_ACCESS_KEY_ID', ''),
    'tce_model_secret_access_key' => env('TCE_SECRET_ACCESS_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Premium Feature URLs
    |--------------------------------------------------------------------------
    |
    | URLs for the premium feature landing page CTA buttons.
    |
    */
    'premium_contact_url' => env('PACKAGE_PLG_PREMIUM_CONTACT_URL', 'https://www.processmaker.com/contact'),
    'premium_demo_url' => env('PACKAGE_PLG_PREMIUM_DEMO_URL', 'https://www.processmaker.com/request-demo'),

    /*
    |--------------------------------------------------------------------------
    | Transcript Standalone Feature Flag
    |--------------------------------------------------------------------------
    |
    | This option controls whether the transcript standalone feature is enabled or not.
    | When enabled, the system will only allow independent processing
    | of the transcript and not the advanced features available.
    */
    'enable_transcript_standalone' => env('ENABLE_TRANSCRIPT_STANDALONE', false),

    /*
    |--------------------------------------------------------------------------
    | QA Case Check
    |--------------------------------------------------------------------------
    |
    | This option controls whether the QA case check is enabled or not.
    | When enabled, the system will check the case data against the QA case data schema.
    |
    */
    'qa_case_check' => env('QA_CASE_CHECK', false),

    /*
    |--------------------------------------------------------------------------
    | TCE Custom Login View
    |--------------------------------------------------------------------------
    |
    | When enabled, registers package-plg::auth.login as ProcessMaker login
    | page (config app.login_view). Set ENABLE_TCE_LOGIN=false to disable.
    | LOGIN_VIEW in the host .env takes precedence when set.
    |
    */
    'enable_tce_login' => env('ENABLE_TCE_LOGIN', false),
    'login_view' => 'package-plg::auth.login',

    /*
    |--------------------------------------------------------------------------
    | Prospect Premium Feature Flag
    |--------------------------------------------------------------------------
    |
    | This option controls whether the prospect premium feature is enabled or not.
    | When enabled, the system will allow the prospect premium feature.
    |
    */
    'enable_prospect_premium' => env('ENABLE_PROSPECT_PREMIUM', false),

    /*
    |--------------------------------------------------------------------------
    | Recommended Programs Limit
    |--------------------------------------------------------------------------
    |
    | Caps how many recommended programs listRecommendedPrograms returns.
    | Typical values: 6 (default), 10, or 20. Invalid or empty values fall
    | back to 6.
    |
    */
    'recommended_programs_limit' => env('PROSPECT_PREMIUM_RECOMMENDED_PROGRAMS_LIMIT', 6),

    /*
    |--------------------------------------------------------------------------
    | Max Selected Programs
    |--------------------------------------------------------------------------
    |
    | The maximum number of programs that can be selected in the prospect premium feature.
    |
    */
    'max_selected_programs' => env('PROSPECT_PREMIUM_MAX_SELECTED_PROGRAMS', 6),

    /*
    | Component builder
    |--------------------------------------------------------------------------
    |
    | The designer reads and writes Vue files in the package and can run a
    | production build. Off by default; set COMPONENT_BUILDER_ENABLED=true to enable.
    |
    */
    'component_builder' => [
        'enabled' => env('COMPONENT_BUILDER_ENABLED', true),
        'node_bin_path' => env('NODE_BIN_PATH'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Academic Catalog (central host for AI course matches)
    |--------------------------------------------------------------------------
    |
    | College-plg proxies Course Evaluation AI suggestions and catalog chat
    | to a central package-academic-catalog instance. Base URL is the host
    | only (e.g. https://catalog.example.com); course-matches and query
    | paths are appended. Bearer token is required for the remote API.
    |
    */
    'academic_catalog' => [
        'base_url' => rtrim((string) env('ACADEMIC_CATALOG_BASE_URL', ''), '/'),
        'token' => (string) env('ACADEMIC_CATALOG_TOKEN', ''),
        'timeout_seconds' => (int) env('ACADEMIC_CATALOG_TIMEOUT_SECONDS', 240),
        'default_max_matches' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | JSON Schema templates used to initialize the database catalog
    |--------------------------------------------------------------------------
    */
    'json_profile_templates' => [
        'military' => [
            'label' => 'Military',
            'path' => 'src/Models/Military/Schemas',
            'main_file' => 'application-process.schema.json',
        ],
        'college-v2' => [
            'label' => 'College V2',
            'path' => 'src/Projects/CollegeV2/Domain/Schemas',
            'main_file' => 'application-process.schema.json',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Collections installed by the package
    |--------------------------------------------------------------------------
    */
    'collections' => [
        [
            'name' => 'APP - APV3 - Coll-Configuration',
            'description' => 'Configuration collection for the PLG package.',
            'type' => 'NORMAL',
            'screens' => [
                'create' => 'documentation/collections/app-apv3-coll-configuration/screens/coll-configuration-create.yaml',
                'read' => 'documentation/collections/app-apv3-coll-configuration/screens/coll-configuration-view.yaml',
                'update' => 'documentation/collections/app-apv3-coll-configuration/screens/coll-configuration-create.yaml',
            ],
            'record_template' => 'documentation/collections/app-apv3-coll-configuration/data/record-template.json',
        ],
    ],
];
