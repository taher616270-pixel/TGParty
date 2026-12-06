<div class="box box-primary">
    <div class="box-header with-border">
        <h3 class="box-title">{{ __('Server Artisan Console') }}</h3>
    </div>
    <div class="box-body">
        <p>{{ __('Enter a Laravel Artisan command. It runs on this application server, not on GitHub or your phone.') }}</p>
        <form id="artisan-runner-form">
            @csrf
            <div class="form-group">
                <label for="artisan-command">{{ __('Command') }}</label>
                <input id="artisan-command" class="form-control" type="text" maxlength="1000"
                       placeholder="php artisan feature:install profile --apply" autocomplete="off" required>
            </div>
            <button id="artisan-run" type="submit" class="btn btn-primary">
                <i class="fa fa-play"></i> {{ __('Execute command') }}
            </button>
        </form>
        <hr>
        <label>{{ __('Execution result') }}</label>
        <pre id="artisan-output" style="min-height:130px;max-height:55vh;overflow:auto;white-space:pre-wrap;word-break:break-word;">{{ __('Waiting for a command.') }}</pre>
    </div>
</div>
<script>
(function () {
    var form = document.getElementById('artisan-runner-form');
    var input = document.getElementById('artisan-command');
    var button = document.getElementById('artisan-run');
    var output = document.getElementById('artisan-output');
    var token = form.querySelector('input[name="_token"]').value;

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!input.value.trim() || button.disabled) return;
        button.disabled = true;
        output.textContent = @json(__('Command is running...'));
        var body = new URLSearchParams();
        body.set('_token', token);
        body.set('command', input.value.trim());

        fetch(@json(admin_url('artisan-runner/execute')), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: body.toString()
        }).then(function (response) {
            return response.json().then(function (data) {
                if (!response.ok && !data.output) throw new Error('HTTP ' + response.status);
                return data;
            });
        }).then(function (data) {
            output.textContent = (data.ok ? 'SUCCESS' : 'FAILED') +
                (data.exit_code === undefined ? '' : ' (exit ' + data.exit_code + ')') +
                '\\n\\n' + (data.output || '');
        }).catch(function (error) {
            output.textContent = 'REQUEST FAILED\\n' + error.message;
        }).finally(function () {
            button.disabled = false;
        });
    });
})();
</script>
