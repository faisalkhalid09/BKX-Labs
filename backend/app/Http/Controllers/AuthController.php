<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Mail\StoreOtpMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email:rfc'],
            'password' => ['required'],
            'cf_turnstile_token' => ['required', 'string'],
        ], [
            'cf_turnstile_token.required' => 'Please complete the CAPTCHA.'
        ]);

        // Verify Cloudflare Turnstile CAPTCHA
        $turnstileResponse = Http::asForm()->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'secret' => config('services.turnstile.secret'),
            'response' => $request->cf_turnstile_token,
            'remoteip' => $request->ip()
        ]);

        if (!$turnstileResponse->json('success')) {
            \App\Models\SecurityLog::create([
                'ip_address' => $request->ip(),
                'endpoint' => '/login',
                'method' => 'POST',
                'payload' => json_encode($request->except('password')),
                'threat_type' => 'Failed CAPTCHA (Login)'
            ]);
            return back()->withErrors(['cf_turnstile_token' => 'CAPTCHA verification failed. Please try again.'])->onlyInput('email');
        }

        if (RateLimiter::tooManyAttempts('otp.generate:' . $request->ip() . '|' . $request->input('email'), 3)) {
            return back()->withErrors(['email' => 'Too many attempts. Please try again in 5 minutes.'])->onlyInput('email');
        }

        $user = User::where('email', $request->email)->first();
        if (RateLimiter::tooManyAttempts('login:' . $request->ip(), 10)) {
            Log::alert('Suspicious login activity (brute force attempt) from IP: ' . $request->ip());
            return back()->withErrors(['email' => 'Too many login attempts. Please try again later.'])->onlyInput('email');
        }

        if ($user && is_null($user->password)) {
            return back()->withErrors(['email' => 'This account is linked with Google. Please sign in with Google.'])->onlyInput('email');
        }

        if (Auth::validate($credentials)) {
            RateLimiter::clear('login:' . $request->ip());
            RateLimiter::hit('otp.generate:' . $request->ip() . '|' . $request->input('email'), 300);
            
            $this->generateAndSendOtp($credentials['email']);
            
            $request->session()->put('pending_login', $credentials['email']);
            $request->session()->put('pending_remember', $request->boolean('remember'));
            
            return redirect()->route('verify.otp');
        }

        RateLimiter::hit('login:' . $request->ip(), 600); // 10 min throttle

        return back()->withErrors(['email' => 'Invalid credentials.'])->onlyInput('email');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name'                  => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'email:rfc', 'unique:users'],
            'password'              => ['required', 'min:8', 'confirmed'],
            'terms'                 => ['accepted'],
            'cf_turnstile_token'    => ['required', 'string'],
        ], [
            'cf_turnstile_token.required' => 'Please complete the CAPTCHA.'
        ]);

        // Verify Cloudflare Turnstile CAPTCHA
        $turnstileResponse = Http::asForm()->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'secret' => config('services.turnstile.secret'),
            'response' => $request->cf_turnstile_token,
            'remoteip' => $request->ip()
        ]);

        if (!$turnstileResponse->json('success')) {
            \App\Models\SecurityLog::create([
                'ip_address' => $request->ip(),
                'endpoint' => '/register',
                'method' => 'POST',
                'payload' => json_encode($request->except(['password', 'password_confirmation'])),
                'threat_type' => 'Failed CAPTCHA (Register)'
            ]);
            return back()->withErrors(['cf_turnstile_token' => 'CAPTCHA verification failed. Please try again.'])->onlyInput('name', 'email');
        }

        if (RateLimiter::tooManyAttempts('otp.generate:' . $request->ip() . '|' . $request->input('email'), 3)) {
            return back()->withErrors(['email' => 'Too many attempts. Please try again in 5 minutes.'])->onlyInput('name', 'email');
        }

        RateLimiter::hit('otp.generate:' . $request->ip() . '|' . $request->input('email'), 300);

        // Store hash so we don't store raw password in session
        $data['password'] = Hash::make($data['password']);
        
        $request->session()->put('pending_registration', $data);
        
        $this->generateAndSendOtp($data['email']);

        return redirect()->route('verify.otp');
    }

    protected function generateAndSendOtp(string $email)
    {
        $otp = (string) random_int(100000, 999999);
        Cache::put('otp_verify_' . $email, $otp, now()->addMinutes(30));
        
        dispatch(function () use ($email, $otp) {
            Mail::to($email)->send(new StoreOtpMail($otp));
        })->afterResponse();
    }

    public function showVerifyOtp(Request $request)
    {
        $email = $request->session()->get('pending_login') ?? $request->session()->get('pending_registration')['email'] ?? null;

        if (!$email) {
            return redirect()->route('login');
        }
        
        return view('auth.verify-otp', ['email' => $email]);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'size:6']]);

        $email = $request->session()->get('pending_login') ?? $request->session()->get('pending_registration')['email'] ?? null;

        if (!$email) {
            return redirect()->route('login')->withErrors(['email' => 'Session expired. Please try again.']);
        }

        if (RateLimiter::tooManyAttempts('otp.verify:' . $request->ip(), 5)) {
            return back()->withErrors(['code' => 'Too many attempts. Please try again in 1 minute.']);
        }

        $cachedOtp = Cache::get('otp_verify_' . $email);

        if (!$cachedOtp || $cachedOtp !== $request->code) {
            RateLimiter::hit('otp.verify:' . $request->ip(), 60);
            return back()->withErrors(['code' => 'Invalid or expired code.']);
        }

        RateLimiter::clear('otp.verify:' . $request->ip());
        Cache::forget('otp_verify_' . $email);

        if ($request->session()->has('pending_registration')) {
            $data = $request->session()->get('pending_registration');
            $user = User::create([
                'name'     => $data['name'],
                'email'    => $data['email'],
                'password' => $data['password'],
            ]);
            $request->session()->forget('pending_registration');
            
            Mail::to($user->email)->send(new \App\Mail\WelcomeMail($user));
            
            Auth::login($user);
        } else {
            $user = User::where('email', $email)->first();
            $remember = $request->session()->get('pending_remember', false);
            $request->session()->forget(['pending_login', 'pending_remember']);
            Auth::login($user, $remember);
        }

        $request->session()->regenerate();
        Auth::user()->update(['last_login_at' => now()]);

        return redirect()->intended(route('store.index'));
    }
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('store.index');
    }
}

