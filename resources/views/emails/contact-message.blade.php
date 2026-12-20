New contact message from the PredictChain website.

Name: {{ $data['name'] }}
Email: {{ $data['email'] }}
Phone: {{ $data['phone'] ?? '—' }}
Branch: {{ $data['branch_id'] ?? 'Any branch' }}
Subject: {{ $data['subject'] ?? 'General question' }}

Message:
{{ $data['message'] }}
