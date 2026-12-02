@extends('admin.layouts.app')
@section('title', 'Services Category')
@section('page_name', 'Services Category')
@section('subpage_name', 'New Service Category')
@section('content')
    <section class="content">

        <div class="card-modern mb-3">

            <div class="card-header bg-transparent ">
                <div class="row">
                    <div class="col-md-6">
                        {{ __('Service Category') }}
                    </div>
                    <div class="col-md-6">

                    </div>
                </div>
            </div>
            {!! Form::open(['route' => 'services-category.store', 'method' => 'POST', 'class' => 'form-horizontal']) !!}
            <div class="card-body">
                <div class="form-group row">
                    <label for="category_name" class="col-md-2 col-form-label">{{ __('Name') }} <span class="text-danger">*</span></label>
                    <div class="col-md-10">
                        <input type="text" id="category_name" class="form-control @error('category_name') is-invalid @enderror" name="category_name"
                            value="{{ old('category_name') }}" placeholder="Category Name" required>
                        @error('category_name')
                            <span class="invalid-feedback d-block" role="alert">{{ $message }}</span>
                        @enderror
                    </div>
                </div>

                <div class="form-group row">
                    <label for="category_code" class="col-md-2 col-form-label">{{ __('Code') }} <span class="text-danger">*</span></label>
                    <div class="col-md-10">
                        <input type="text" id="category_code" class="form-control @error('category_code') is-invalid @enderror" name="category_code"
                            value="{{ old('category_code') }}" placeholder="Category Code" required>
                        @error('category_code')
                            <span class="invalid-feedback d-block" role="alert">{{ $message }}</span>
                        @enderror
                    </div>
                </div>

                <div class="form-group row">
                    <label for="department_id" class="col-md-2 col-form-label">{{ __('Department') }}</label>
                    <div class="col-md-10">
                        <select name="department_id" id="department_id" class="form-control @error('department_id') is-invalid @enderror">
                            <option value="">-- {{ __('Select Operating Department (Optional)') }} --</option>
                            @if(isset($departments))
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}" {{ old('department_id') == $dept->id ? 'selected' : '' }}>
                                        {{ $dept->name }} {{ $dept->code ? "({$dept->code})" : '' }}
                                    </option>
                                @endforeach
                            @endif
                        </select>
                        @error('department_id')
                            <span class="invalid-feedback d-block" role="alert">{{ $message }}</span>
                        @enderror
                        <small class="form-text text-muted">{{ __('Services under this category will default to this department for revenue attribution and reporting.') }}</small>
                    </div>
                </div>

                <div class="form-group row">
                    <label for="category_description" class="col-md-2 col-form-label">{{ __('Description') }}</label>
                    <div class="col-md-10">
                        <textarea class="form-control @error('category_description') is-invalid @enderror" rows="4" name="category_description" id="category_description" placeholder="Category Description">{{ old('category_description') }}</textarea>
                        @error('category_description')
                            <span class="invalid-feedback d-block" role="alert">{{ $message }}</span>
                        @enderror
                    </div>
                </div>

            </div>
            <div class="card-footer bg-transparent">
                <div class="form-group row">
                    <div class="col-md-6"><a href="{{ route('services-category.index') }}" class="btn btn-success"> <i
                                class="fa fa-close"></i> Back</a></div>
                    <div class="col-md-6 "><button type="submit" class="btn btn-primary pull-right"> <i
                                class="fa fa-send"></i> Submit</button></div>
                </div>
            </div>
            {!! Form::close() !!}
        </div>

    </section>
@endsection
