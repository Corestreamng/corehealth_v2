@extends('admin.layouts.app')

@section('title', 'Create Account Group')
@section('page_name', 'Accounting')
@section('subpage_name', 'Create Account Group')

@section('content')
@include('accounting.partials.breadcrumb', ['items' => [
    ['label' => 'Chart of Accounts', 'url' => route('accounting.chart-of-accounts.index'), 'icon' => 'mdi-file-tree'],
    ['label' => 'Create Account Group', 'url' => '#', 'icon' => 'mdi-folder-plus']
]])

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1">Create Account Group</h4>
            <p class="text-muted mb-0">Add a new account group under an account class</p>
        </div>
        <div>
            <a href="{{ route('accounting.chart-of-accounts.index') }}" class="btn btn-outline-secondary">
                <i class="mdi mdi-arrow-left mr-1"></i> Back
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card-modern shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Account Group Details</h6>
                </div>
                <div class="card-body">
                    <form action="{{ route('accounting.chart-of-accounts.groups.store') }}" method="POST">
                        @csrf

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Account Class <span class="text-danger">*</span></label>
                                <select name="account_class_id" class="form-control @error('account_class_id') is-invalid @enderror" required>
                                    <option value="">Select Class</option>
                                    @foreach($classes as $class)
                                        <option value="{{ $class->id }}" {{ old('account_class_id') == $class->id ? 'selected' : '' }}>
                                            {{ $class->code }} - {{ $class->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('account_class_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Group Code <span class="text-danger">*</span></label>
                                <input type="text" name="group_code" class="form-control @error('group_code') is-invalid @enderror"
                                       value="{{ old('group_code') }}" placeholder="e.g., 101" maxlength="10" required>
                                @error('group_code')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Group Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                                   value="{{ old('name') }}" placeholder="e.g., Current Assets" maxlength="100" required>
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control @error('description') is-invalid @enderror"
                                      rows="3" maxlength="500" placeholder="Optional notes about this account group">{{ old('description') }}</textarea>
                            @error('description')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="d-flex justify-content-end">
                            <a href="{{ route('accounting.chart-of-accounts.index') }}" class="btn btn-outline-secondary mr-2">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="mdi mdi-check mr-1"></i> Create Group
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
