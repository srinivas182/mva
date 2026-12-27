<section class="gen gen-apply" id="apply"><div class="wrap narrow">
 <h2>{{ $b['title'] }}</h2>
 @if ($b['lead'] !== '')<p>{{ $b['lead'] }}</p>@endif
 @if (session('applied'))
  <div class="note" role="status"><b>{{ $b['thanks'] !== '' ? $b['thanks'] : 'Thank you. We will call you within 3 working days.' }}</b></div>
 @else
  <form method="post" action="/partners/apply" novalidate>
   @csrf
   <label>Organisation or your name<input name="organisation" required maxlength="160" value="{{ old('organisation') }}" autocomplete="organization"></label>
   <label>You are a
    <select name="kind" required>
     @foreach (\App\Models\Partner::KINDS as $k => $label)<option value="{{ $k }}" @selected(old('kind', ($b['kind'] ?? 'any') === 'sponsor' ? 'sponsor' : null) === $k)>{{ $label }}</option>@endforeach
    </select>
   </label>
   <label>Contact person<input name="contact_name" required maxlength="120" value="{{ old('contact_name') }}" autocomplete="name"></label>
   <label>Mobile number<input name="phone" required inputmode="tel" maxlength="13" value="{{ old('phone') }}" autocomplete="tel"></label>
   <label>Email (for signing in)<input name="email" type="email" required maxlength="160" value="{{ old('email') }}" autocomplete="email"></label>
   <label>State
    <select name="state" required>
     <option value="">Choose…</option>
     @foreach (array_keys(config('billing.states')) as $st)<option value="{{ $st }}" @selected(old('state') === $st)>{{ $st }}</option>@endforeach
    </select>
   </label>
   <label>Town or city<input name="city" required maxlength="80" value="{{ old('city') }}"></label>
   <label>{{ ($b['kind'] ?? 'any') === 'sponsor' ? 'Students you would like to sponsor (roughly)' : 'Students you reach (roughly)' }}<input name="students" type="number" min="1" inputmode="numeric" value="{{ old('students') }}"></label>
   <label class="full">Anything we should know (optional)<textarea name="message" rows="3" maxlength="1000">{{ old('message') }}</textarea></label>
   <label class="hp" aria-hidden="true">Leave empty<input name="website" tabindex="-1" autocomplete="off"></label>
   <label class="check full"><input type="checkbox" name="adult" value="1" @checked(old('adult'))>I am 18 or older, or I apply for an organisation.</label>
   @if ($errors->any())<p class="err full" role="alert">{{ $errors->first() }}</p>@endif
   @php($turnstile = app(\App\Services\Security\BotCheck::class)->publicConfig()['turnstile_site_key'])
   @if ($turnstile)
    {{-- Sprint 26A: Cloudflare's quiet human check --}}
    <div class="full cf-turnstile" data-sitekey="{{ $turnstile }}" data-theme="light"></div>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
   @endif
   <div class="full"><button class="btn gold" type="submit">{{ $b['button'] !== '' ? $b['button'] : 'Apply to partner' }}</button></div>
  </form>
 @endif
</div></section>
