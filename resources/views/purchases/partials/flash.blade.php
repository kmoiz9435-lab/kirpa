@if ($errors->any())
    <div class="alert alert-error" role="alert">
        <strong>Please review the highlighted fields.</strong>
        <ul class="alert-list">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if (session('success'))
    <span class="js-flash-toast" data-type="success" data-message="{{ session('success') }}" hidden></span>
    <div class="alert alert-success" role="status">{{ session('success') }}</div>
@endif

@if (session('error'))
    <span class="js-flash-toast" data-type="error" data-message="{{ session('error') }}" hidden></span>
    <div class="alert alert-error" role="alert">{{ session('error') }}</div>
@endif
