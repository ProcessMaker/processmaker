@extends('layouts.layoutnextvite', ['content_margin'=>''])

@section('title')
  {{__('Edit Process')}}
@endsection

@section('sidebar')
    @include('layouts.sidebar', ['sidebar'=> Menu::get('sidebar_processes')])
@endsection

@section('content')
    <div class="sr-only">{{ __('A mouse and keyboard are required to use the modeler.') }}</div>
    <div id="modeler-app">
    </div>
@endsection

@section('meta')
<meta name="anonymous-user-id" content="{{ app(\ProcessMaker\Models\AnonymousUser::class)->id }}">
@endsection

@section('css')
<style>
div.main {
  position: relative;
}

#modeler-app {
  position: relative;
  width: 100%;
  max-width: 100%;
  height: 100%;
  max-height: 100%;
}
#modeler-app #breadcrumbs {
  width: auto;
  max-width: calc(100% - 520px);
}
#modeler-app #breadcrumbs .breadcrumb {
  flex-wrap: nowrap;
}
a {
  text-decoration: none;
  background-color: transparent;
}
</style>
@yield('extra_css')
@endsection

@section('js')
  @include('shared.monaco')
  <script>
  window.temporal = window.temporal || {};
  window.temporal.breadcrumbData = [
    {
      'text':'{{__('Designer')}}',
      'url':'{{route('processes.index')}}'
    },
    {
      'text':'{{__('Processes')}}',
      'url':'{{route('processes.index')}}'
    },
    {
      'text':'{{__('Modeler')}}',
      'url':''
    },
    {
      'text':'{{$process->name}}',
      'url':''
    },
  ];

  window.temporal.defaultEmailNotification = @json($defaultEmailNotification);

  window.temporal.multiplayer = {
    broadcaster: @json(config('multiplayer.default')),
    host: @json(config('multiplayer.url') !== 'null' ? config('multiplayer.url') : null),
    enabled: @json(
      filter_var(config('multiplayer.enabled'), FILTER_VALIDATE_BOOLEAN)
      && config('multiplayer.url') !== 'null'
      && config('multiplayer.url')
    ),
  };
  window.temporal.PMBlockList = @json($pmBlockList);
  window.temporal.ExternalIntegrationsList = @json($externalIntegrationsList);
  window.temporal.modeler = {
    process: @json($process),
    autoSaveDelay: @json($autoSaveDelay),
    xml: @json($process->bpmn),
    isVersionsInstalled: @json($isVersionsInstalled),
    isDraft: @json($isDraft),
    processName: @json($process->name),
    signalPermissions: @json($signalPermissions),
    // list of toggles in assignment rules
    configurables: ['SECTION_TITLE:ASSIGNMENT_OPTIONS', 'SELF_SERVICE', 'LOCK_TASK_ASSIGNMENT', 'ALLOW_REASSIGNMENT'],
    // list of items for assignment Types dropdown list
    assignmentTypes: [
      { value: "user_group", label: "Users / Groups" },
      { value: "previous_task_assignee", label: "Previous Task Assignee" },
      { value: "requester", label: "Request Starter" },
      { value: "process_variable", label: "Process Variable" },
      { value: "rule_expression", label: "Rule Expression" },
      { value: "process_manager", label: "Process Manager" },
    ],
    countProcessCategories: @json($countProcessCategories),
    countScreenCategories: @json($countScreenCategories),
    countScriptCategories: @json($countScriptCategories),
    screenTypes: @json($screenTypes),
    scriptExecutors: @json($scriptExecutors),
    isProjectsInstalled: @json($isProjectsInstalled),
    isPackageAiInstalled: @json($isPackageAiInstalled),
    isAiGenerated: @json($isAiGenerated),
    runAsUserDefault: @json($runAsUserDefault),
    abPublish: @json($abPublish),
    alternative: @json($alternative),
    draftAlternative: @json($draftAlternative),
    launchpad: @json($launchpad),
  };
  window.temporal.warnings = @json($process->warnings);
  window.temporal.tceCustomizationEnable = @json($isTceCustomization);
  </script>
  @vite(['resources/js/processes/modeler/globals.js'])
  @vite(['resources/js/processes/modeler/loaderModeler.js'])
  @vite(['resources/js/leave-warning.js'])
  @vite(['resources/js/processes/modeler/initialLoad.js'])
  @foreach($modelerPackageScripts as $script)
    @if(($script['type'] ?? '') === 'module')
      <script type="module" src="{{ $script['src'] }}"></script>
    @else
      <script defer src="{{ $script['src'] }}"></script>
    @endif
  @endforeach
  @vite(['resources/js/processes/modeler/index.js'])
  @yield('extra_js')
@endsection
